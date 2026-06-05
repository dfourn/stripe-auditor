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
import java.util.Set;

/**
 * STRIPE004: Missing idempotency key on a create/mutating call.
 * Fires on {@code Resource.create(params)} with no second {@code RequestOptions} argument.
 *
 * <p>Conservative by design: if any {@code RequestOptions} is passed (literal or variable) we
 * assume the key may be set and stay quiet, to avoid false positives.
 */
public final class Stripe004IdempotencyKey implements Rule {

    /** Stripe resources whose static {@code create} performs a mutating, retry-sensitive call. */
    private static final Set<String> CREATABLE = Set.of(
            "PaymentIntent", "Charge", "Customer", "Refund", "Subscription", "SetupIntent",
            "Transfer", "Payout", "Invoice", "InvoiceItem", "PaymentMethod", "Quote",
            "Session", "Plan", "Price", "Product", "Coupon", "PromotionCode", "Source", "Token");

    @Override public String id() { return "STRIPE004"; }
    @Override public String title() { return "Missing idempotency key on create/mutating call"; }
    @Override public Severity severity() { return Severity.HIGH; }
    @Override public String docs() { return "https://docs.stripe.com/api/idempotent_requests"; }

    @Override public String why() {
        return "Network retries (timeouts, redeploys, client retries) can resend a create request. "
                + "Without an idempotency key, Stripe treats the retry as a new operation and you "
                + "double-charge the customer or create duplicate resources.";
    }

    @Override public String remediation() {
        return "Pass a stable idempotency key per logical operation via RequestOptions: "
                + "RequestOptions.builder().setIdempotencyKey(orderId).build(), then "
                + "PaymentIntent.create(params, options). Derive the key from your own order/request id "
                + "so a retry reuses it.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }
        List<RuleFinding> out = new ArrayList<>();
        for (MethodCallExpr call : cu.findAll(MethodCallExpr.class)) {
            if (!Ast.methodName(call).equals("create")) {
                continue;
            }
            String scope = Ast.scopeText(call);
            if (!CREATABLE.contains(scope)) {
                continue;
            }
            // Require the type to actually be a Stripe import, so a domain class named
            // Product/Customer/Session/Token/etc. does not trigger a false positive.
            if (!ctx.importsStripeType(scope)) {
                continue;
            }
            if (call.getArguments().size() >= 2) {
                continue; // a RequestOptions was passed, assume idempotency may be set
            }
            int line = Ast.line(call);
            out.add(new RuleFinding(line, Ast.column(call),
                    Ast.scopeText(call) + ".create has no RequestOptions / idempotency key. "
                            + "A retry can duplicate this operation.",
                    ctx.snippetAt(line)));
        }
        return out;
    }
}
