package fixtures.bad;

import com.stripe.model.Event;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RestController;

// STRIPE001: a Stripe webhook handler that never verifies the signature.
@RestController
public class UnverifiedWebhook {

    @PostMapping("/webhooks/stripe")
    public String handle(@RequestBody String payload) {
        Event event = Event.GSON.fromJson(payload, Event.class); // trusts the body blindly
        return "ok " + event.getType();
    }
}
