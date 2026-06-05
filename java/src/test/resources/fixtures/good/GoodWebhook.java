package fixtures.good;

import com.stripe.model.Event;
import com.stripe.net.Webhook;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestHeader;
import org.springframework.web.bind.annotation.RestController;

// Correct: raw String body + Stripe-Signature header + constructEvent verification.
@RestController
public class GoodWebhook {

    private static final String SECRET = System.getenv("STRIPE_WEBHOOK_SECRET");

    @PostMapping("/webhooks/stripe")
    public String handle(@RequestBody String payload,
                         @RequestHeader("Stripe-Signature") String sig) throws Exception {
        Event event = Webhook.constructEvent(payload, sig, SECRET);
        return "ok " + event.getType();
    }
}
