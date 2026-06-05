package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.body.CallableDeclaration;
import com.github.javaparser.ast.body.FieldDeclaration;
import com.github.javaparser.ast.body.Parameter;
import com.github.javaparser.ast.body.TypeDeclaration;
import com.github.javaparser.ast.body.VariableDeclarator;
import com.github.javaparser.ast.expr.CastExpr;
import com.github.javaparser.ast.expr.DoubleLiteralExpr;
import com.github.javaparser.ast.expr.Expression;
import com.github.javaparser.ast.expr.MethodCallExpr;
import com.github.javaparser.ast.expr.NameExpr;
import dev.dfourn.stripeauditor.Ast;
import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.ArrayList;
import java.util.HashSet;
import java.util.List;
import java.util.Set;

/**
 * STRIPE008: Money handled as a float.
 * Stripe amounts are integers in the currency's minor unit (e.g. cents). Fires when a Stripe
 * {@code setAmount(...)} receives a value built from floating point, a double/float literal, a
 * {@code (double)}/{@code (float)} cast, a {@code .doubleValue()}/{@code .floatValue()} call, or a
 * reference to a double/float-typed variable (the classic {@code (long)(priceDollars * 100)} bug).
 * Correct integer minor-unit math, e.g. {@code (long)(qty * unitPriceCents)}, is not flagged.
 */
public final class Stripe008MoneyFloat implements Rule {

    @Override public String id() { return "STRIPE008"; }
    @Override public String title() { return "Money as float / zero-decimal currency bug"; }
    @Override public Severity severity() { return Severity.HIGH; }
    @Override public String docs() { return "https://docs.stripe.com/currencies#zero-decimal"; }

    @Override public String why() {
        return "Floating-point can't represent most decimal money exactly, so amounts computed as "
                + "doubles drift (19.99 * 100 = 1998.9999...). Stripe expects an integer amount in the "
                + "minor unit; floats lead to off-by-one charges and rounding losses.";
    }

    @Override public String remediation() {
        return "Work in integer minor units (long cents) end-to-end, or use BigDecimal and convert "
                + "with setScale(0, RoundingMode.HALF_UP).longValueExact(). Never derive a Stripe "
                + "amount from a double.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }
        // Stripe amount setters live on com.stripe.param.*Params builders; require that import so a
        // non-Stripe builder's setAmount(...) is not flagged.
        if (!ctx.source().contains("com.stripe.param")) {
            return List.of();
        }
        List<RuleFinding> out = new ArrayList<>();
        for (MethodCallExpr call : cu.findAll(MethodCallExpr.class)) {
            Expression amount = amountArg(call);
            if (amount != null && isFloatMoney(amount)) {
                int line = Ast.line(call);
                out.add(new RuleFinding(line, Ast.column(call),
                        "Stripe amount is derived from floating-point arithmetic. Amounts must be "
                                + "integers in the currency's minor unit (e.g. cents).",
                        ctx.snippetAt(line)));
            }
        }
        return out;
    }

    private static Expression amountArg(MethodCallExpr call) {
        // Only the Stripe params builder setter, avoids generic amount(...) / put("amount", ...) sinks.
        if (call.getNameAsString().equals("setAmount") && call.getArguments().size() >= 1) {
            return call.getArgument(0);
        }
        return null;
    }

    private static boolean isFloatMoney(Expression expr) {
        // Explicit float signals: a double/float literal (100.0), a (double)/(float) cast, or a
        // .doubleValue()/.floatValue() call.
        if (!expr.findAll(DoubleLiteralExpr.class).isEmpty()) {
            return true;
        }
        for (CastExpr c : expr.findAll(CastExpr.class)) {
            if (isFloatType(c.getType().asString())) {
                return true;
            }
        }
        for (MethodCallExpr m : expr.findAll(MethodCallExpr.class)) {
            if (m.getNameAsString().equals("doubleValue") || m.getNameAsString().equals("floatValue")) {
                return true;
            }
        }
        // Or a reference to a double/float-typed variable/parameter/field in scope, catches the
        // canonical (long)(priceDollars * 100) bug where the float-ness is in the variable's type,
        // not a literal. We do NOT flag (long)(int * int): that's correct integer minor-unit math.
        Set<String> floats = floatNamesInScope(expr);
        if (!floats.isEmpty()) {
            for (NameExpr n : expr.findAll(NameExpr.class)) {
                if (floats.contains(n.getNameAsString())) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Names of double/float-typed parameters, locals, and fields visible to {@code expr}. */
    private static Set<String> floatNamesInScope(Expression expr) {
        Set<String> names = new HashSet<>();
        expr.findAncestor(CallableDeclaration.class).ifPresent(callable -> {
            for (Parameter p : callable.findAll(Parameter.class)) {
                if (isFloatType(p.getType().asString())) {
                    names.add(p.getNameAsString());
                }
            }
            for (VariableDeclarator v : callable.findAll(VariableDeclarator.class)) {
                if (isFloatType(v.getType().asString())) {
                    names.add(v.getNameAsString());
                }
            }
        });
        expr.findAncestor(TypeDeclaration.class).ifPresent(type -> {
            for (FieldDeclaration f : type.findAll(FieldDeclaration.class)) {
                for (VariableDeclarator v : f.getVariables()) {
                    if (isFloatType(v.getType().asString())) {
                        names.add(v.getNameAsString());
                    }
                }
            }
        });
        return names;
    }

    private static boolean isFloatType(String t) {
        // Deliberately excludes BigDecimal, that's the recommended fix, not a footgun.
        return t.equals("double") || t.equals("float") || t.equals("Double") || t.equals("Float");
    }
}
