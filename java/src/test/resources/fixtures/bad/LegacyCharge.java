package fixtures.bad;

import com.stripe.model.Charge;
import com.stripe.param.ChargeCreateParams;

// STRIPE005 (legacy Charges API) + STRIPE004 (no idempotency key on the create call).
public class LegacyCharge {
    public Charge pay() throws Exception {
        ChargeCreateParams params = ChargeCreateParams.builder()
                .setAmount(2000L)
                .setCurrency("usd")
                .build();
        return Charge.create(params);
    }
}
