package fixtures.good;

import com.stripe.model.Event;

// Negative control: a Stripe-using file with generic "number"/"expYear" fields that are NOT
// card data. STRIPE011 must NOT fire on these (only cvc/cvv/cardNumber/pan count).
public class ConfigObject {
    int number;     // a page number, not a card number
    int expYear;    // an expiry year for something unrelated

    public String describe(Event event) {
        return event.getType() + " page " + number + " year " + expYear;
    }
}
