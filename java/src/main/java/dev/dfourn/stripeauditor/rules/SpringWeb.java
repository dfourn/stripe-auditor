package dev.dfourn.stripeauditor.rules;

import com.github.javaparser.ast.body.MethodDeclaration;
import com.github.javaparser.ast.body.Parameter;
import com.github.javaparser.ast.expr.AnnotationExpr;
import com.github.javaparser.ast.expr.StringLiteralExpr;

import java.util.List;
import java.util.Locale;
import java.util.Set;

/** Helpers for recognising Spring MVC request handlers and their annotations. */
final class SpringWeb {

    private SpringWeb() {
    }

    private static final Set<String> MAPPING_ANNOTATIONS = Set.of(
            "PostMapping", "RequestMapping", "PutMapping", "PatchMapping");

    static boolean isRequestHandler(MethodDeclaration m) {
        return m.getAnnotations().stream()
                .anyMatch(a -> MAPPING_ANNOTATIONS.contains(a.getNameAsString()));
    }

    /** All string-literal values found in the method's mapping annotations (path/value). */
    static String mappingText(MethodDeclaration m) {
        StringBuilder sb = new StringBuilder();
        for (AnnotationExpr a : m.getAnnotations()) {
            if (MAPPING_ANNOTATIONS.contains(a.getNameAsString())) {
                a.findAll(StringLiteralExpr.class).forEach(s -> sb.append(s.asString()).append(' '));
            }
        }
        return sb.toString().toLowerCase(Locale.ROOT);
    }

    static boolean hasParamAnnotated(MethodDeclaration m, String annotation) {
        return m.getParameters().stream()
                .anyMatch(p -> p.getAnnotations().stream()
                        .anyMatch(a -> a.getNameAsString().equals(annotation)));
    }

    /** The @RequestBody parameter, if any. */
    static Parameter requestBodyParam(MethodDeclaration m) {
        return m.getParameters().stream()
                .filter(p -> p.getAnnotations().stream()
                        .anyMatch(a -> a.getNameAsString().equals("RequestBody")))
                .findFirst().orElse(null);
    }

    /** True if any @RequestHeader on the method references the Stripe-Signature header. */
    static boolean readsStripeSignatureHeader(MethodDeclaration m) {
        for (Parameter p : m.getParameters()) {
            for (AnnotationExpr a : p.getAnnotations()) {
                if (a.getNameAsString().equals("RequestHeader")) {
                    List<StringLiteralExpr> strings = a.findAll(StringLiteralExpr.class);
                    for (StringLiteralExpr s : strings) {
                        if (s.asString().toLowerCase(Locale.ROOT).contains("stripe-signature")) {
                            return true;
                        }
                    }
                }
            }
        }
        // Fallback: explicit header lookup in the body.
        String body = m.getBody().map(Object::toString).orElse("").toLowerCase(Locale.ROOT);
        return body.contains("stripe-signature");
    }
}
