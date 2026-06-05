package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.body.MethodDeclaration;
import com.github.javaparser.ast.body.Parameter;
import dev.dfourn.stripeauditor.Ast;
import dev.dfourn.stripeauditor.FileContext;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.RuleFinding;
import dev.dfourn.stripeauditor.Severity;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

/**
 * STRIPE003: Webhook verified against a parsed (not raw) body.
 * Fires when a Stripe webhook handler verifies the signature but binds the request body as a
 * deserialized object ({@code @RequestBody Event}/DTO) instead of the raw {@code String}/{@code byte[]}.
 * Jackson re-serialization changes the bytes, so the signature will never match.
 */
public final class Stripe003RawBody implements Rule {

    @Override public String id() { return "STRIPE003"; }
    @Override public String title() { return "Webhook verified against parsed (not raw) body"; }
    @Override public Severity severity() { return Severity.CRITICAL; }
    @Override public String docs() { return "https://docs.stripe.com/webhooks#endpoint-instructions"; }

    @Override public String why() {
        return "Signature verification must run against the exact raw request bytes. If Spring "
                + "deserializes the body into an object and you reconstruct the payload from it, the "
                + "bytes differ and constructEvent will reject every event, or worse, you skip "
                + "verification to make it work.";
    }

    @Override public String remediation() {
        return "Bind the raw body: public ResponseEntity<String> handle(@RequestBody String payload, "
                + "@RequestHeader(\"Stripe-Signature\") String sig). Pass that exact String to "
                + "Webhook.constructEvent. Do not bind @RequestBody Event/DTO for the webhook route.";
    }

    @Override
    public List<RuleFinding> check(FileContext ctx) {
        CompilationUnit cu = ctx.ast();
        if (cu == null) {
            return List.of();
        }
        // Only relevant when they actually verify, otherwise STRIPE001 owns it.
        if (!ctx.source().contains("constructEvent")) {
            return List.of();
        }

        List<RuleFinding> out = new ArrayList<>();
        for (MethodDeclaration m : cu.findAll(MethodDeclaration.class)) {
            if (!SpringWeb.isRequestHandler(m)) {
                continue;
            }
            String mapping = SpringWeb.mappingText(m);
            String name = m.getNameAsString().toLowerCase(Locale.ROOT);
            boolean looksLikeWebhook = mapping.contains("webhook") || name.contains("webhook")
                    || mapping.contains("stripe") || name.contains("stripe");
            if (!looksLikeWebhook) {
                continue;
            }
            Parameter body = SpringWeb.requestBodyParam(m);
            if (body == null) {
                continue;
            }
            String type = body.getType().asString();
            if (type.equals("String") || type.equals("byte[]")) {
                continue; // raw body, correct
            }
            int line = Ast.line(body);
            out.add(new RuleFinding(line, Ast.column(body),
                    "Webhook handler binds @RequestBody " + type + " (a deserialized object) but verifies "
                            + "the signature. Verification needs the raw String/byte[] payload; the parsed "
                            + "object cannot reproduce the original bytes.",
                    ctx.snippetAt(line)));
        }
        return out;
    }
}
