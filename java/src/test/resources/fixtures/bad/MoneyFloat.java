package fixtures.bad;

import com.stripe.param.PaymentIntentCreateParams;

// STRIPE008: amount derived from floating-point dollars.
public class MoneyFloat {
    public PaymentIntentCreateParams build(double priceDollars) {
        return PaymentIntentCreateParams.builder()
                .setAmount((long) (priceDollars * 100))
                .setCurrency("usd")
                .build();
    }
}
