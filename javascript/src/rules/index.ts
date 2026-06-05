import type { Rule } from "../types.js";
import { stripe001 } from "./stripe001-webhook-signature.js";
import { stripe002 } from "./stripe002-secret-key-exposed.js";
import { stripe003 } from "./stripe003-raw-body.js";
import { stripe004 } from "./stripe004-idempotency-key.js";
import { stripe005 } from "./stripe005-legacy-charges.js";
import { stripe006 } from "./stripe006-pinned-api-version.js";
import { stripe007 } from "./stripe007-sca-status.js";
import { stripe008 } from "./stripe008-money-float.js";
import { stripe009 } from "./stripe009-idempotent-handler.js";
import { stripe010 } from "./stripe010-error-handling.js";
import { stripe011 } from "./stripe011-pci-card-data.js";

/** All rules, ordered by severity (criticals first). */
export const rules: Rule[] = [
  stripe001,
  stripe002,
  stripe003,
  stripe004,
  stripe005,
  stripe006,
  stripe007,
  stripe008,
  stripe011,
  stripe009,
  stripe010,
];

export function ruleById(id: string): Rule | undefined {
  return rules.find((r) => r.id === id);
}
