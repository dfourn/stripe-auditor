package fixtures.good;

import java.util.List;

// No Stripe usage at all, must be completely silent.
public class NonStripe {
    public int page(int number, int expYear, List<String> items) {
        int total = number * expYear;
        return total + items.size();
    }
}
