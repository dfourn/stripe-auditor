package fixtures.bad;

import com.stripe.exception.StripeException;
import com.stripe.model.PaymentIntent;

// STRIPE010: StripeException is caught and swallowed (empty catch).
public class SwallowedException {
    public PaymentIntent lookup(String id) {
        try {
            return PaymentIntent.retrieve(id);
        } catch (StripeException e) {
            // ignore and carry on as if nothing failed
        }
        return null;
    }
}
