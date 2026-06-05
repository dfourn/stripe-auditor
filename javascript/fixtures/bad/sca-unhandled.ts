// BAD: STRIPE007: PaymentIntent success assumed, status never checked.
// Also STRIPE004 (no idempotencyKey) and STRIPE010 (no try/catch).
import Stripe from "stripe";

const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string, {
  apiVersion: "2024-06-20",
});

export async function pay(amount: number, currency: string) {
  const intent = await stripe.paymentIntents.create({
    amount,
    currency,
    confirm: true,
    payment_method: "pm_card_visa",
  });
  // Assumes success without checking intent.status.
  return { paid: true, id: intent.id };
}
