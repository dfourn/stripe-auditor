package fixtures.bad;

import com.stripe.Stripe;

// STRIPE002: hardcoded live secret key.
public class SecretKey {
    public void init() {
        Stripe.apiKey = "sk_live_NOTAREALKEY";
    }
}
