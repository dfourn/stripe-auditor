package fixtures.good;

import com.stripe.model.Event;
import jakarta.servlet.http.HttpServletRequest;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RestController;

// Negative control: verification is delegated to a service. The controller itself has no
// constructEvent and reads no header, but it calls a verifier, STRIPE001 must NOT fire.
@RestController
public class DelegatedWebhook {
    private final WebhookVerifier verifier;

    public DelegatedWebhook(WebhookVerifier verifier) {
        this.verifier = verifier;
    }

    @PostMapping("/webhooks/stripe")
    public String handle(@RequestBody String payload, HttpServletRequest request) {
        Event event = verifier.verifyAndParse(payload, request);
        return "ok " + event.getType();
    }
}
