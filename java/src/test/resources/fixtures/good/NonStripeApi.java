package fixtures.good;

import com.stripe.model.Event; // uses Stripe (rules run), but does NOT import Product/Charge/PaymentIntent
import com.myapp.Product;       // a DOMAIN class that merely shares a name with a Stripe resource

// Negative control for false positives. None of these should fire:
//  - Product.create(dto): STRIPE004/005 (Product is not a Stripe import)
//  - dialog.confirm(): STRIPE007 (receiver is not intent-shaped)
//  - cvcCount: STRIPE011 (substring, not an exact card-field name)
//  - report.setAmount((long)(cvcCount * 2)): STRIPE008 (no com.stripe.param import; integer math)
public class NonStripeApi {
    int cvcCount;

    public void run(Dialog dialog, Report report, ProductDto dto, Event event) {
        dialog.confirm();
        Product.create(dto);
        report.setAmount((long) (cvcCount * 2));
        System.out.println(event.getType());
    }
}
