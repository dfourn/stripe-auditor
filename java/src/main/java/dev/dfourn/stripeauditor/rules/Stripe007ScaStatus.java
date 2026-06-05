package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.expr.MethodCallExpr;
import dev.dfourn.stripeauditor.Ast;
import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.List;
import java.util.Locale;

/**
 * STRIPE007: Unhandled SCA / PaymentIntent status.
 * Fires when a file creates or confirms a PaymentIntent but never inspects {@code getStatus()}.
 * Success is being assumed; cards that require authentication (3D Secure) will never complete.
 */
public final class Stripe007ScaStatus implements Rule {

    @Override public String id() { return "STRIPE007"; }
    @Override public String title() { return "Unhandled SCA / PaymentIntent status"; }
    @Override public Severity severity() { return Severity.HIGH; }
    @Override public String docs() { return "https://docs.stripe.com/payments/paymentintents/lifecycle"; }

    @Override public String why() {
        return "A PaymentIntent can land in requires_action / requires_confirmation rather than "
                + "succeeded. If you never check the status, you treat unauthenticated payments as "
                + "paid and SCA cards silently fail to complete.";
    }

    @Override public String remediation() {
        return "Branch on paymentIntent.getStatus(). On REQUIRES_ACTION / requires_action, return the "
                + "client_secret to the client and complete authentication (Payment Element / "
                + "handleNextAction); only treat \"succeeded\" as paid.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }

        boolean checksStatus = cu.findAll(MethodCallExpr.class).stream()
                .anyMatch(c -> c.getNameAsString().equals("getStatus"));
        if (checksStatus) {
            return List.of();
        }

        for (MethodCallExpr call : cu.findAll(MethodCallExpr.class)) {
            String name = Ast.methodName(call);
            String scope = Ast.scopeText(call);
            boolean creates = name.equals("create") && scope.equals("PaymentIntent")
                    && ctx.importsStripeType("PaymentIntent");
            // confirm() only on an intent-shaped receiver (paymentIntent.confirm()), not dialog.confirm()
            boolean confirms = name.equals("confirm") && scope.toLowerCase(Locale.ROOT).contains("intent");
            if (creates || confirms) {
                int line = Ast.line(call);
                return List.of(new RuleFinding(line, Ast.column(call),
                        "PaymentIntent created/confirmed here, but the file never checks getStatus(). "
                                + "Statuses like requires_action are ignored, so SCA payments will not complete.",
                        ctx.snippetAt(line)));
            }
        }
        return List.of();
    }
}
