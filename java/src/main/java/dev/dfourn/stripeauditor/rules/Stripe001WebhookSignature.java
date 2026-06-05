package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.body.MethodDeclaration;
import com.github.javaparser.ast.expr.MethodCallExpr;
import dev.dfourn.stripeauditor.Ast;
import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

/**
 * STRIPE001: Webhook signature not verified.
 * Fires when a Spring request handler looks like a Stripe webhook endpoint but the file never
 * calls {@code Webhook.constructEvent} and the handler never reads the Stripe-Signature header.
 *
 * <p>Deliberately requires a Stripe association (a "stripe" mapping path / method name, or the
 * file using the Stripe SDK) so it does not fire on unrelated webhook handlers (e.g. GitHub).
 */
public final class Stripe001WebhookSignature implements Rule {

    @Override public String id() { return "STRIPE001"; }
    @Override public String title() { return "Webhook signature not verified"; }
    @Override public Severity severity() { return Severity.CRITICAL; }
    // A handler that never verifies often does not import the SDK at all.
    @Override public boolean scanAllFiles() { return true; }
    @Override public String docs() { return "https://docs.stripe.com/webhooks#verify-events"; }

    @Override public String why() {
        return "Without signature verification, anyone can POST a forged event to your endpoint and "
                + "trigger fulfilment, credits, or account changes. The signature is the only proof "
                + "an event actually came from Stripe.";
    }

    @Override public String remediation() {
        return "Verify every webhook with the raw request body: "
                + "Event event = Webhook.constructEvent(payload, sigHeader, endpointSecret); "
                + "return HTTP 400 if it throws.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }
        // Benefit of the doubt: if the file verifies anywhere, assume the handler is covered.
        if (ctx.source().contains("constructEvent")) {
            return List.of();
        }

        List<RuleFinding> out = new ArrayList<>();
        for (MethodDeclaration m : cu.findAll(MethodDeclaration.class)) {
            if (!SpringWeb.isRequestHandler(m)) {
                continue;
            }
            String mapping = SpringWeb.mappingText(m);
            String name = m.getNameAsString().toLowerCase(Locale.ROOT);
            boolean looksLikeWebhook = mapping.contains("webhook") || name.contains("webhook");
            if (!looksLikeWebhook) {
                continue;
            }
            boolean stripeAssociated = mapping.contains("stripe") || name.contains("stripe") || ctx.usesStripe();
            if (!stripeAssociated) {
                continue; // e.g. a GitHub webhook handler, not our concern
            }
            if (SpringWeb.readsStripeSignatureHeader(m)) {
                continue; // reading the header suggests manual verification, give benefit of doubt
            }
            if (delegatesVerification(m)) {
                continue; // verification likely delegated to a helper/service (e.g. verifier.verify(...))
            }
            int line = Ast.line(m);
            out.add(new RuleFinding(line, 1,
                    "This Spring handler looks like a Stripe webhook endpoint but the file never calls "
                            + "Webhook.constructEvent and the handler never reads the Stripe-Signature header. "
                            + "Events are not authenticated.",
                    ctx.snippetAt(line)));
        }
        return out;
    }

    /** True if the handler calls a method whose name suggests it delegates signature verification. */
    private static boolean delegatesVerification(MethodDeclaration m) {
        return m.getBody()
                .map(b -> b.findAll(MethodCallExpr.class).stream()
                        .anyMatch(c -> c.getNameAsString().toLowerCase(Locale.ROOT).contains("verif")))
                .orElse(false);
    }
}
