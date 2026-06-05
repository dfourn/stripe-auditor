package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.stmt.BlockStmt;
import com.github.javaparser.ast.stmt.CatchClause;
import com.github.javaparser.ast.stmt.ExpressionStmt;
import com.github.javaparser.ast.stmt.Statement;
import com.github.javaparser.ast.stmt.ThrowStmt;
import com.github.javaparser.ast.stmt.TryStmt;
import com.github.javaparser.ast.expr.MethodCallExpr;
import dev.dfourn.stripeauditor.Ast;
import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.ArrayList;
import java.util.List;
import java.util.Set;

/**
 * STRIPE010: StripeException caught and swallowed.
 * Java forces you to handle the checked {@code StripeException}, so the real footgun is catching
 * it and doing nothing useful, an empty catch, or one that only logs and continues as if the
 * call succeeded.
 */
public final class Stripe010SwallowedException implements Rule {

    private static final Set<String> GENERIC = Set.of("Exception", "Throwable", "RuntimeException");
    private static final Set<String> LOG_METHODS = Set.of(
            "printStackTrace", "error", "warn", "warning", "info", "debug", "trace",
            "log", "println", "print", "severe", "fine");
    private static final Set<String> STRIPE_CALLS = Set.of(
            "create", "confirm", "retrieve", "update", "cancel", "capture", "constructEvent", "list");

    @Override public String id() { return "STRIPE010"; }
    @Override public String title() { return "Stripe call error swallowed"; }
    @Override public Severity severity() { return Severity.MEDIUM; }
    @Override public String docs() { return "https://docs.stripe.com/error-handling"; }

    @Override public String why() {
        return "Swallowing a StripeException (empty catch, or log-and-continue) means a failed "
                + "charge, declined card, or rate-limit looks like success to the rest of your code. "
                + "You ship orders that were never paid for and lose the error context.";
    }

    @Override public String remediation() {
        return "Handle the failure: map CardException/RateLimitException/etc. to a user-facing error, "
                + "roll back the transaction, and surface a non-2xx response. Rethrow as a domain "
                + "exception rather than logging and falling through.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }
        List<RuleFinding> out = new ArrayList<>();
        for (CatchClause cc : cu.findAll(CatchClause.class)) {
            String type = cc.getParameter().getType().asString();
            boolean caughtStripe = type.contains("StripeException");
            boolean caughtGeneric = isGeneric(type);
            if (!caughtStripe && !caughtGeneric) {
                continue;
            }
            // For a generic catch, only flag if the try actually wraps a Stripe call.
            if (!caughtStripe && !tryWrapsStripeCall(cc)) {
                continue;
            }
            if (!isSwallow(cc.getBody())) {
                continue;
            }
            int line = Ast.line(cc);
            out.add(new RuleFinding(line, Ast.column(cc),
                    "Caught " + type + " but the handler only logs / is empty, the failure is "
                            + "swallowed and execution continues as if the Stripe call succeeded.",
                    ctx.snippetAt(line)));
        }
        return out;
    }

    private static boolean isGeneric(String type) {
        for (String token : type.split("\\|")) {
            if (GENERIC.contains(token.trim())) {
                return true;
            }
        }
        return false;
    }

    private static boolean tryWrapsStripeCall(CatchClause cc) {
        TryStmt t = cc.findAncestor(TryStmt.class).orElse(null);
        if (t == null) {
            return false;
        }
        return t.getTryBlock().findAll(MethodCallExpr.class).stream()
                .anyMatch(m -> STRIPE_CALLS.contains(m.getNameAsString()));
    }

    private static boolean isSwallow(BlockStmt body) {
        if (body.getStatements().isEmpty()) {
            return true;
        }
        for (Statement s : body.getStatements()) {
            if (s instanceof ThrowStmt) {
                return false;
            }
            if (!(s instanceof ExpressionStmt es) || !(es.getExpression() instanceof MethodCallExpr call)) {
                return false; // some real handling statement (return, assignment, other call, etc.)
            }
            if (!LOG_METHODS.contains(call.getNameAsString())) {
                return false;
            }
        }
        return true;
    }
}
