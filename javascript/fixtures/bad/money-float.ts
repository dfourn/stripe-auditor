// BAD: STRIPE008: float amount and naive *100 conversion.
import Stripe from "stripe";

const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string, {
  apiVersion: "2024-06-20",
});

export async function checkout(price: string) {
  // amount: 9.99 is a non-integer (STRIPE008).
  const a = await stripe.paymentIntents.create(
    { amount: 9.99, currency: "usd" },
    { idempotencyKey: "x" }
  );

  // price * 100 over-charges JPY/KRW by 100x (STRIPE008).
  const b = await stripe.paymentIntents.create(
    { amount: parseFloat(price) * 100, currency: "jpy" },
    { idempotencyKey: "y" }
  );

  return { a, b };
}
