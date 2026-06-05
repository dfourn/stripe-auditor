package dev.dfourn.stripeauditor.rules;

import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.ArrayList;
import java.util.List;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * STRIPE002: Secret API key exposed.
 * Lexical: a live/test secret or restricted key literal hardcoded in source.
 */
public final class Stripe002SecretKey implements Rule {

    // sk_live_..., sk_test_..., rk_live_..., rk_test_...
    private static final Pattern KEY = Pattern.compile("\\b((?:sk|rk)_(?:live|test)_)[A-Za-z0-9]{6,}");

    @Override public String id() { return "STRIPE002"; }
    @Override public String title() { return "Secret API key exposed"; }
    @Override public Severity severity() { return Severity.CRITICAL; }
    @Override public boolean scanAllFiles() { return true; }
    @Override public String docs() { return "https://docs.stripe.com/keys#safe-keys"; }

    @Override public String why() {
        return "A hardcoded secret key in source is a credential leak: anyone with repository "
                + "access (or anyone who finds it in git history or a built artifact) can move money, "
                + "read customer data, and issue refunds on your account.";
    }

    @Override public String remediation() {
        return "Never hardcode secret keys. Load from an environment variable or secret manager "
                + "(System.getenv(\"STRIPE_SECRET_KEY\")). If a key was committed, roll it in the "
                + "Stripe Dashboard immediately. Browser/client code may only use the publishable key (pk_...).";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        List<RuleFinding> out = new ArrayList<>();
        String[] lines = ctx.source().split("\n", -1);
        for (int i = 0; i < lines.length; i++) {
            Matcher m = KEY.matcher(lines[i]);
            while (m.find()) {
                String redacted = m.group(1) + "***";
                out.add(new RuleFinding(
                        i + 1, m.start() + 1,
                        "Hardcoded secret key literal (" + redacted + "). Treat it as compromised and roll it.",
                        ctx.snippetAt(i + 1)));
            }
        }
        return out;
    }
}
