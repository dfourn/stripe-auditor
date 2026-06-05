package fixtures.bad;

import com.stripe.model.PaymentIntent;

// STRIPE011: raw card fields (cardNumber + cvc) handled on the server.
public class PciCardData {
    public void charge(String cardNumber, String cvc, int expYear) {
        // These should never reach the backend in raw form.
        System.out.println("charging " + cardNumber + " / " + cvc + " exp " + expYear);
    }
}
