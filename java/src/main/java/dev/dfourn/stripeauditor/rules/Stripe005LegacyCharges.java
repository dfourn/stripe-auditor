package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.expr.MethodCallExpr;
import dev.dfourn.stripeauditor.Ast;
import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.ArrayList;
import java.util.List;

/**
 * STRIPE005: Legacy Charges API used for a new payment.
 * Precise: a {@code Charge.create(...)} call. The Charges API predates SCA / 3D Secure.
 */
public final class Stripe005LegacyCharges implements Rule {

    @Override public String id() { return "STRIPE005"; }
    @Override public String title() { return "Legacy Charges API used for a new payment"; }
    @Override public Severity severity() { return Severity.HIGH; }
    @Override public String docs() {
        return "https://docs.stripe.com/payments/payment-intents/migration/charges";
    }

    @Override public String why() {
        return "The Charges API does not support SCA / 3D Secure, so card payments that require "
                + "authentication will fail in markets where it is mandated (e.g. the EEA). New "
                + "integrations should create a PaymentIntent instead.";
    }

    @Override public String remediation() {
        return "Use the Payment Intents API, which handles the full SCA lifecycle: "
                + "PaymentIntent.create(PaymentIntentCreateParams.builder()...build()). "
                + "Prefer Checkout or the Payment Element on the client.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }
        List<RuleFinding> out = new ArrayList<>();
        for (MethodCallExpr call : cu.findAll(MethodCallExpr.class)) {
            if (Ast.methodName(call).equals("create") && Ast.scopeText(call).equals("Charge")
                    && ctx.importsStripeType("Charge")) {
                int line = Ast.line(call);
                out.add(new RuleFinding(line, Ast.column(call),
                        "Charge.create uses the legacy Charges API, which cannot complete SCA / 3D Secure "
                                + "authentication. Use PaymentIntent.create instead.",
                        ctx.snippetAt(line)));
            }
        }
        return out;
    }
}
