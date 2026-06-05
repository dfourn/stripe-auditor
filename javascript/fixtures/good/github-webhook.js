// GOOD (negative control): a NON-Stripe webhook handler.
// STRIPE001 must NOT fire here, there is no Stripe association at all.
const express = require("express");
const app = express();

app.post("/webhooks/github", express.json(), (req, res) => {
  const event = req.body;
  if (event.action === "opened") {
    handlePullRequest(event);
  }
  res.json({ received: true });
});

function handlePullRequest(event) {}
