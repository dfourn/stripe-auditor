package fixtures.bad;

import com.stripe.model.Event;
import com.stripe.net.Webhook;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestHeader;
import org.springframework.web.bind.annotation.RestController;

// STRIPE003: verifies the signature, but binds the body as a parsed Event (not the raw String).
@RestController
public class ParsedBodyWebhook {

    @PostMapping("/webhooks/stripe")
    public String handle(@RequestBody Event event,
                         @RequestHeader("Stripe-Signature") String sig) throws Exception {
        // The parsed Event can never reproduce the exact bytes constructEvent needs.
        Event verified = Webhook.constructEvent(event.toJson(), sig, "whsec_123");
        return "ok " + verified.getType();
    }
}
