// BAD: STRIPE011: raw card data assembled on the server.
import Stripe from "stripe";

const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string, {
  apiVersion: "2024-06-20",
});

export async function badTokenize(cardNumber: string, cvc: string) {
  const card = {
    number: cardNumber,
    exp_month: 12,
    exp_year: 2030,
    cvc: cvc,
  };
  return await stripe.paymentMethods.create(
    { type: "card", card },
    { idempotencyKey: "k" }
  );
}
