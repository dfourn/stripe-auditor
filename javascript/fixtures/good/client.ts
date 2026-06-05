// GOOD: browser-side Stripe.js using only the publishable key (pk_...).
// No secret key, no raw card data (Elements tokenizes on the client).
import { loadStripe } from "@stripe/stripe-js";

const stripePromise = loadStripe(
  "pk_live_51HxXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX"
);

export async function confirm(clientSecret: string) {
  const stripe = await stripePromise;
  if (!stripe) return;
  // The Payment Element collects card data; the server never sees the PAN.
  return stripe.confirmPayment({
    clientSecret,
    confirmParams: { return_url: "https://example.com/return" },
  });
}
