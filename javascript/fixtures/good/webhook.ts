// GOOD: verified signature, raw body, event.id de-dupe, pinned version.
import express from "express";
import Stripe from "stripe";

const app = express();
const stripe = new Stripe(process.env.STRIPE_SECRET_KEY as string, {
  apiVersion: "2024-06-20",
});

const processedEvents = new Set<string>();

app.post(
  "/webhook",
  express.raw({ type: "application/json" }),
  (req, res) => {
    const sig = req.headers["stripe-signature"] as string;
    let event: Stripe.Event;
    try {
      event = stripe.webhooks.constructEvent(
        req.body,
        sig,
        process.env.STRIPE_WEBHOOK_SECRET as string
      );
    } catch (err) {
      return res.status(400).send(`Webhook Error: ${(err as Error).message}`);
    }

    // Idempotent: skip events we have already handled (dedupe on event.id).
    if (processedEvents.has(event.id)) {
      return res.json({ received: true, duplicate: true });
    }
    processedEvents.add(event.id);

    if (event.type === "checkout.session.completed") {
      fulfill(event.data.object);
    }
    res.json({ received: true });
  }
);

function fulfill(session: unknown) {}
