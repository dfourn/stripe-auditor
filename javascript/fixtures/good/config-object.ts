// GOOD (negative control): a Stripe file with a generic { number, exp_year } object that is
// NOT card data. STRIPE011 must NOT fire, it requires cvc, or a full exp_month+exp_year pair,
// alongside number.
import Stripe from "stripe";

const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string, {
  apiVersion: "2024-06-20",
});

export function pageConfig(number: number, exp_year: number) {
  return { number, exp_year, limit: 100 };
}

export { stripe };
