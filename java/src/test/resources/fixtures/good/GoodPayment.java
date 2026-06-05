package fixtures.good;

import com.stripe.exception.StripeException;
import com.stripe.model.PaymentIntent;
import com.stripe.net.RequestOptions;
import com.stripe.param.PaymentIntentCreateParams;

// Correct: integer minor units, idempotency key, status handled, errors handled.
public class GoodPayment {
    public String pay(long amountInCents, String orderId) {
        try {
            PaymentIntentCreateParams params = PaymentIntentCreateParams.builder()
                    .setAmount(amountInCents)
                    .setCurrency("usd")
                    .build();
            RequestOptions options = RequestOptions.builder()
                    .setIdempotencyKey(orderId)
                    .build();
            PaymentIntent intent = PaymentIntent.create(params, options);
            if ("requires_action".equals(intent.getStatus())) {
                return intent.getClientSecret();
            }
            return intent.getStatus();
        } catch (StripeException e) {
            throw new IllegalStateException("payment failed for order " + orderId, e);
        }
    }
}
