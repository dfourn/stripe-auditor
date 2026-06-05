package fixtures.good;

import com.stripe.model.PaymentIntent;
import com.stripe.net.RequestOptions;
import com.stripe.param.PaymentIntentCreateParams;

// Negative control: idempotency key passed via a RequestOptions VARIABLE (not an inline literal).
// STRIPE004 must NOT false-positive here.
public class IdempotentViaVariable {
    public String pay(long amountInCents, RequestOptions options) throws Exception {
        PaymentIntentCreateParams params = PaymentIntentCreateParams.builder()
                .setAmount(amountInCents)
                .setCurrency("usd")
                .build();
        PaymentIntent intent = PaymentIntent.create(params, options);
        return intent.getStatus();
    }
}
