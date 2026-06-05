// BAD: STRIPE003: verifies, but express.json() is applied app-wide with no
// raw-body carve-out. Also STRIPE009 (no event.id dedupe).
const express = require("express");
const Stripe = require("stripe");
const app = express();
const stripe = new Stripe(process.env.STRIPE_SECRET_KEY, {
  apiVersion: "2024-06-20",
});

app.use(express.json());

app.post("/webhook", (req, res) => {
  const sig = req.headers["stripe-signature"];
  let event;
  try {
    event = stripe.webhooks.constructEvent(
      req.body,
      sig,
      process.env.STRIPE_WEBHOOK_SECRET
    );
  } catch (err) {
    return res.status(400).send(`Webhook Error: ${err.message}`);
  }
  if (event.type === "invoice.paid") {
    grantAccess(event.data.object);
  }
  res.json({ received: true });
});

function grantAccess(invoice) {}
