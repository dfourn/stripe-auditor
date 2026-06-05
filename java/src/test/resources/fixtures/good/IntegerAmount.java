package fixtures.good;

import com.stripe.param.PaymentIntentCreateParams;

// Negative control: correct integer minor-unit math. STRIPE008 must NOT fire on (long)(long * long).
public class IntegerAmount {
    public PaymentIntentCreateParams build(long quantity, long unitPriceCents) {
        return PaymentIntentCreateParams.builder()
                .setAmount((long) (quantity * unitPriceCents))
                .setCurrency("usd")
                .build();
    }
}
