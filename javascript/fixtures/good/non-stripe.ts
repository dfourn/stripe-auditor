// GOOD: a file with no Stripe involvement. The auditor must stay silent
// (usesStripe gate) even though it has floats and money-ish names.
export function total(items: { price: number }[]): number {
  return items.reduce((sum, i) => sum + i.price * 100, 0);
}

export async function fetchUser(id: string) {
  return await fetch(`/api/users/${id}`).then((r) => r.json());
}
