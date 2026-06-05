package dev.dfourn.stripeauditor;

import com.github.javaparser.ast.Node;
import com.github.javaparser.ast.expr.MethodCallExpr;

/** Small helpers over JavaParser nodes. */
public final class Ast {

    private Ast() {
    }

    /** 1-based line of a node, or 1 if unknown. */
    public static int line(Node n) {
        return n.getBegin().map(p -> p.line).orElse(1);
    }

    /** 1-based column of a node, or 1 if unknown. */
    public static int column(Node n) {
        return n.getBegin().map(p -> p.column).orElse(1);
    }

    /** The method name of a call, e.g. {@code stripe.charges.create(...)} -> "create". */
    public static String methodName(MethodCallExpr call) {
        return call.getNameAsString();
    }

    /**
     * The textual scope of a call as written, e.g. for {@code Charge.create(...)} returns
     * "Charge"; for {@code PaymentIntent.create(...)} returns "PaymentIntent". Empty if none.
     */
    public static String scopeText(MethodCallExpr call) {
        return call.getScope().map(Node::toString).orElse("");
    }

    /** True if {@code node} is lexically inside a node of the given type. */
    public static boolean isInside(Node node, Class<? extends Node> ancestor) {
        return node.findAncestor(ancestor).isPresent();
    }
}
