// BAD: STRIPE005: legacy Charges API. STRIPE004: no idempotencyKey.
// STRIPE010: no error handling.
import Stripe from "stripe";

const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string, {
  apiVersion: "2024-06-20",
});

export async function chargeCard(token: string, amount: number) {
  const charge = await stripe.charges.create({
    amount,
    currency: "usd",
    source: token,
  });
  return charge;
}
