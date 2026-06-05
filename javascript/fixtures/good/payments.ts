// GOOD: pinned version, idempotency key, status handled, error handling,
// integer amounts, no secret key literal.
import Stripe from "stripe";

const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string, {
  apiVersion: "2024-06-20",
});

export async function pay(amountMinor: number, currency: string, orderId: string) {
  try {
    const intent = await stripe.paymentIntents.create(
      {
        amount: amountMinor,
        currency,
        automatic_payment_methods: { enabled: true },
      },
      { idempotencyKey: orderId }
    );

    if (intent.status === "requires_action") {
      return { requiresAction: true, clientSecret: intent.client_secret };
    }
    if (intent.status === "succeeded") {
      return { paid: true, id: intent.id };
    }
    return { pending: true, status: intent.status };
  } catch (err) {
    if (err instanceof Stripe.errors.StripeCardError) {
      return { declined: true, message: err.message };
    }
    throw err;
  }
}

export async function newCustomer(email: string, reqId: string) {
  return await stripe.customers
    .create({ email }, { idempotencyKey: reqId })
    .catch((err: unknown) => {
      throw err;
    });
}
