// BAD: STRIPE006: client constructed with no apiVersion.
import Stripe from "stripe";

export const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string);
