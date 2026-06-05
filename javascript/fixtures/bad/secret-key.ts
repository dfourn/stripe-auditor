// BAD: STRIPE002: hardcoded secret key, and STRIPE006: no apiVersion.
import Stripe from "stripe";

const stripe = new Stripe("sk_live_NOTAREALKEY");

export async function createCustomer(email: string) {
  // STRIPE004: no idempotencyKey. STRIPE010: no try/catch.
  return await stripe.customers.create({ email });
}
