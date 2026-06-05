package fixtures.bad;

import com.stripe.model.PaymentIntent;
import com.stripe.param.PaymentIntentCreateParams;

// STRIPE004: PaymentIntent.create with no RequestOptions / idempotency key.
// (Status is checked, so STRIPE007 stays quiet, this isolates STRIPE004.)
public class MissingIdempotency {
    public String pay() throws Exception {
        PaymentIntentCreateParams params = PaymentIntentCreateParams.builder()
                .setAmount(2000L)
                .setCurrency("usd")
                .build();
        PaymentIntent intent = PaymentIntent.create(params);
        return intent.getStatus();
    }
}
