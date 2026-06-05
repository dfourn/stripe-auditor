package fixtures.good;

import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RestController;

// Negative control: a NON-Stripe webhook handler. STRIPE001 must NOT fire here.
@RestController
public class GitHubWebhook {

    @PostMapping("/webhooks/github")
    public String handle(@RequestBody String payload) {
        return "received github event: " + payload.length();
    }
}
