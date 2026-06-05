// BAD: STRIPE001: webhook handler that never verifies the signature.
const express = require("express");
const app = express();

app.post("/stripe/webhook", express.json(), (req, res) => {
  const event = req.body;
  switch (event.type) {
    case "checkout.session.completed":
      fulfillOrder(event.data.object);
      break;
    case "payment_intent.succeeded":
      markPaid(event.data.object);
      break;
  }
  res.json({ received: true });
});

function fulfillOrder(session) {}
function markPaid(pi) {}
