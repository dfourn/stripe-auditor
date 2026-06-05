package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.body.Parameter;
import com.github.javaparser.ast.body.VariableDeclarator;
import com.github.javaparser.ast.expr.StringLiteralExpr;
import dev.dfourn.stripeauditor.Ast;
import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Set;

/**
 * STRIPE011: Possible raw card data handling (PCI).
 * Flags identifiers/keys that strongly indicate raw card data (a CVC/CVV, or an explicitly
 * card-number-named field) in a file that uses Stripe. Deliberately conservative, it ignores
 * generic names like {@code number} or {@code expYear}, and reports each distinct identifier once
 *, so it does not cry wolf on unrelated config objects.
 */
public final class Stripe011PciCardData implements Rule {

    @Override public String id() { return "STRIPE011"; }
    @Override public String title() { return "Possible raw card data handling (PCI)"; }
    @Override public Severity severity() { return Severity.HIGH; }
    @Override public String docs() {
        return "https://docs.stripe.com/security/guide#validating-pci-compliance";
    }

    @Override public String why() {
        return "Touching a raw card number or CVC in your own code drags your servers into PCI DSS "
                + "scope (potentially SAQ D) and risks leaking card data through logs or storage. "
                + "Stripe is built so raw card details never reach your backend.";
    }

    @Override public String remediation() {
        return "Never let raw PAN/CVC reach your server. Tokenize on the client with Stripe.js / "
                + "Elements or the mobile SDKs and send only the resulting token / PaymentMethod id. "
                + "If you truly need raw-card APIs, you are taking on full PCI scope, confirm that is intended.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }

        // name(lowercased) -> first line seen. Dedupes repeated uses of the same variable.
        Map<String, int[]> hits = new LinkedHashMap<>(); // value: [line, column]

        for (VariableDeclarator v : cu.findAll(VariableDeclarator.class)) {
            consider(v.getNameAsString(), Ast.line(v), Ast.column(v), hits);
        }
        for (Parameter p : cu.findAll(Parameter.class)) {
            consider(p.getNameAsString(), Ast.line(p), Ast.column(p), hits);
        }
        for (StringLiteralExpr s : cu.findAll(StringLiteralExpr.class)) {
            consider(s.asString(), Ast.line(s), Ast.column(s), hits);
        }

        List<RuleFinding> out = new ArrayList<>();
        for (Map.Entry<String, int[]> e : hits.entrySet()) {
            int line = e.getValue()[0];
            out.add(new RuleFinding(line, e.getValue()[1],
                    "Identifier \"" + e.getKey() + "\" suggests raw card data is handled here. If raw "
                            + "PAN/CVC reaches your server you are in PCI scope.",
                    ctx.snippetAt(line)));
        }
        return out;
    }

    // Exact names (case-insensitive), mirroring the JS rule, avoids substring false positives
    // like "cvcCount" or "cvvAlgorithm".
    private static final Set<String> CARD_NAMES = Set.of(
            "cardnumber", "card_number", "cardno", "ccnum", "ccnumber", "pan",
            "cvc", "cvv", "cvc2", "cvv2", "cardcvc", "cardcvv", "securitycode");

    private static void consider(String name, int line, int col, Map<String, int[]> hits) {
        if (CARD_NAMES.contains(name.toLowerCase(Locale.ROOT))) {
            hits.putIfAbsent(name, new int[]{line, col});
        }
    }
}
