// Design-vector checks only. No runtime API, signature verifier, Sync or database access.
import { readFileSync } from "node:fs";
import { createHash } from "node:crypto";
import assert from "node:assert/strict";
import test from "node:test";

const folder = new URL("../docs/contracts/phase6-a1/", import.meta.url);
const schema = JSON.parse(
  readFileSync(new URL("protocol.schema.json", folder), "utf8"),
);
const fixture = JSON.parse(
  readFileSync(new URL("examples.json", folder), "utf8"),
);
const messages = fixture.messages;
const maxU64 = 18446744073709551615n;
const keywords = new Set([
  "$schema",
  "$id",
  "$defs",
  "$ref",
  "title",
  "description",
  "type",
  "properties",
  "required",
  "additionalProperties",
  "items",
  "minItems",
  "maxItems",
  "uniqueItems",
  "oneOf",
  "enum",
  "const",
  "pattern",
  "format",
  "minLength",
  "maxLength",
  "minimum",
  "maximum",
]);

// Intentionally restricted to the keywords used in these design artifacts.
// This is not a general JSON Schema implementation or a production security boundary.
function inspect(definition) {
  for (const key of Object.keys(definition))
    assert(keywords.has(key), `Unsupported design-check keyword: ${key}`);
  if (definition.$ref)
    assert(
      schema.$defs[definition.$ref.replace("#/$defs/", "")],
      "Missing local definition",
    );
  if (definition.type === "object")
    assert.equal(
      definition.additionalProperties,
      false,
      "Objects must be closed",
    );
  for (const child of Object.values(definition.$defs ?? {})) inspect(child);
  for (const child of Object.values(definition.properties ?? {}))
    inspect(child);
  for (const child of definition.oneOf ?? []) inspect(child);
  if (definition.items) inspect(definition.items);
}

function shape(s, value) {
  if (s.$ref) {
    const name = s.$ref.replace("#/$defs/", "");
    shape(schema.$defs[name], value);
    if (name === "u64")
      assert(BigInt(value) <= maxU64, "Unsigned counter overflow");
    return;
  }
  if (s.oneOf) {
    assert.equal(
      s.oneOf.filter((option) => {
        try {
          shape(option, value);
          return true;
        } catch {
          return false;
        }
      }).length,
      1,
      "Exactly one closed message profile must match",
    );
  }
  if ("const" in s) assert.deepEqual(value, s.const);
  if (s.enum)
    assert(
      s.enum.some(
        (candidate) => JSON.stringify(candidate) === JSON.stringify(value),
      ),
      "Unknown enum value",
    );
  if (s.type === "object") {
    assert(
      value !== null && typeof value === "object" && !Array.isArray(value),
      "Object required",
    );
    for (const key of s.required ?? [])
      assert(Object.hasOwn(value, key), `Missing ${key}`);
    for (const key of Object.keys(value)) {
      assert(Object.hasOwn(s.properties, key), `Unknown field ${key}`);
      shape(s.properties[key], value[key]);
    }
  } else if (s.type === "array") {
    assert(Array.isArray(value), "Array required");
    assert(
      value.length >= (s.minItems ?? 0) &&
        value.length <= (s.maxItems ?? Infinity),
    );
    if (s.uniqueItems)
      assert.equal(
        new Set(value.map((item) => JSON.stringify(item))).size,
        value.length,
      );
    for (const item of value) shape(s.items, item);
  } else if (s.type === "string") {
    assert.equal(typeof value, "string");
    assert(
      value.length >= (s.minLength ?? 0) &&
        value.length <= (s.maxLength ?? Infinity),
    );
    if (s.pattern)
      assert(
        new RegExp(s.pattern, "u").test(value),
        "Invalid string representation",
      );
    if (s.format === "date-time")
      assert.equal(new Date(value).toISOString(), value, "Invalid UTC instant");
  } else if (s.type === "integer") {
    assert(Number.isSafeInteger(value), "Safe integer required");
    assert(
      value >= (s.minimum ?? -Infinity) && value <= (s.maximum ?? Infinity),
    );
  }
}

// Canonical fixture subset: ASCII property names, finite safe integers, no float.
// Complete RFC8785/Unicode/duplicate-key parser and cryptographic conformance are future work.
function canonical(value) {
  if (Array.isArray(value)) return `[${value.map(canonical).join(",")}]`;
  if (value !== null && typeof value === "object") {
    const keys = Object.keys(value).sort();
    assert(keys.every((key) => /^[a-z0-9_]+$/.test(key)));
    return `{${keys.map((key) => `${JSON.stringify(key)}:${canonical(value[key])}`).join(",")}}`;
  }
  if (typeof value === "number") assert(Number.isSafeInteger(value));
  return JSON.stringify(value);
}
function digest(value, excluded) {
  return createHash("sha256")
    .update(
      canonical(
        Object.fromEntries(
          Object.entries(value).filter(([key]) => key !== excluded),
        ),
      ),
    )
    .digest("hex");
}
function units(value) {
  shape(schema.$defs.money4, value);
  return BigInt(value.replace(".", ""));
}
function consistent(m) {
  for (const value of Object.values(m)) shape(schema, value);
  const {
    command: c,
    event: e,
    receipt: r,
    ack: a,
    file_ack: f,
    offline_claims: lease,
  } = m;
  for (const value of [c, e, r, a, f]) {
    for (const key of [
      "tenant_id",
      "branch_id",
      "installation_id",
      "owner",
      "authority_epoch",
    ])
      assert.equal(value[key], c[key]);
    assert(BigInt(value.authority_epoch) > 0n);
  }
  assert.equal(c.request_hash, digest(c, "request_hash"));
  assert.equal(e.event_hash, digest(e, "event_hash"));
  assert.equal(r.result_hash, digest(r, "result_hash"));
  assert.equal(e.command_id, c.message_id);
  assert.equal(r.command_id, c.message_id);
  assert.equal(e.command_hash, c.request_hash);
  assert.equal(r.command_hash, c.request_hash);
  assert(r.event_ids.includes(e.message_id));
  assert(a.event_ids.includes(e.message_id));
  assert.equal(a.last_event_hash, e.event_hash);
  assert.equal(a.last_contiguous_sequence, e.sequence);
  assert(BigInt(e.sequence) > 0n);
  assert.equal(f.parent_event_id, e.message_id);
  assert.equal(
    f.bytes,
    String(Buffer.byteLength("SYNTHETIC DESIGN VECTOR ONLY")),
  );
  assert.equal(
    f.sha256,
    createHash("sha256").update("SYNTHETIC DESIGN VECTOR ONLY").digest("hex"),
  );
  for (const type of ["sale", "cash_session"]) {
    const target = c.expected.find(
      (row) => row.type === type && row.id === c.body[`${type}_id`],
    );
    assert(target, "Missing expected domain revision");
    assert.equal(
      r.resources.find((row) => row.type === type && row.id === target.id)
        ?.revision,
      String(BigInt(target.revision) + 1n),
    );
  }
  assert.equal(
    new Set(c.expected.map((row) => `${row.type}:${row.id}`)).size,
    c.expected.length,
  );
  assert.equal(e.body.payment_id, e.subject.id);
  assert.deepEqual(
    r.resources.find((row) => row.type === "payment"),
    e.subject,
  );
  assert.equal(e.body.balance_before, c.body.expected_balance);
  for (const key of [
    "sale_id",
    "cash_session_id",
    "amount",
    "received_amount",
    "tip_allocation_amount",
    "currency",
  ])
    assert.equal(e.body[key], c.body[key]);
  const amount = units(e.body.amount);
  assert(amount > 0n && amount <= units(c.body.expected_balance));
  assert(units(e.body.tip_allocation_amount) <= amount);
  assert.equal(
    units(e.body.received_amount) - amount,
    units(e.body.change_amount),
  );
  assert.equal(
    units(e.body.balance_before) - amount,
    units(e.body.balance_after),
  );
  assert.equal(units(e.body.cash_before) + amount, units(e.body.cash_after));
  for (const key of [
    "tenant_id",
    "branch_id",
    "installation_id",
    "authority_epoch",
  ])
    assert.equal(lease[key], c[key]);
  assert(
    Date.parse(lease.not_before) <= Date.parse(c.created_at) &&
      Date.parse(c.created_at) < Date.parse(lease.not_after),
  );
  assert.equal(lease.license_mode, "local_cloud");
  assert(lease.modules.includes("pos") && lease.modules.includes("cash"));
}

test("design schema uses only checked local keywords and unsigned synthetic vectors", () => {
  inspect(schema);
  assert.equal(
    fixture.purpose,
    "SYNTHETIC_DESIGN_VECTORS_NOT_SIGNED_NOT_LICENSES",
  );
  assert(!JSON.stringify(fixture).includes("private_key"));
});
for (const [name, message] of Object.entries(messages))
  test(`closed design shape: ${name}`, () => shape(schema, message));
test("payment, cash, tip, receipt, sequence, origin and file vectors agree exactly", () =>
  consistent(messages));
test("reordered fixture object keys preserve its hash", () => {
  const reversed = Object.fromEntries(
    Object.entries(messages.command).reverse(),
  );
  assert.equal(digest(reversed, "request_hash"), messages.command.request_hash);
});
test("rejection vector is a different intent without financial events", () => {
  const rejection = messages.rejection_receipt;
  assert.equal(rejection.result_hash, digest(rejection, "result_hash"));
  assert.notEqual(rejection.command_id, messages.command.message_id);
  assert.equal(rejection.outcome, "rejected");
  assert(!("event_ids" in rejection));
  assert.throws(() => shape(schema, { ...rejection, outcome: "committed" }));
});
test("unparsed correlation error carries no tenant or actor metadata", () => {
  const error = { ...messages.error, command_id: null };
  shape(schema, error);
  assert.throws(() =>
    shape(schema, { ...error, tenant_id: messages.command.tenant_id }),
  );
});

const invalidShapes = [
  [
    "newline in UUID",
    (c) => {
      c.tenant_id += "\n";
    },
  ],
  [
    "newline in monetary representation",
    (c) => {
      c.body.amount += "\n";
    },
  ],
  [
    "newline in unsigned counter",
    (c) => {
      c.authority_epoch += "\n";
    },
  ],
  [
    "global numeric identifier",
    (c) => {
      c.tenant_id = 1;
    },
  ],
  [
    "unknown field",
    (c) => {
      c.trusted = true;
    },
  ],
  [
    "unknown payload field",
    (c) => {
      c.body.skip_permissions = true;
    },
  ],
  [
    "unsupported protocol",
    (c) => {
      c.protocol_major = 2;
    },
  ],
  [
    "unknown operation",
    (c) => {
      c.operation = "bank.charge";
    },
  ],
  [
    "money number",
    (c) => {
      c.body.amount = 100.01;
    },
  ],
  [
    "negative amount",
    (c) => {
      c.body.amount = "-1.0000";
    },
  ],
  [
    "scientific amount",
    (c) => {
      c.body.amount = "1e2";
    },
  ],
  [
    "amount precision overflow",
    (c) => {
      c.body.amount = "1.00001";
    },
  ],
  [
    "leading zero amount",
    (c) => {
      c.body.amount = "01.0000";
    },
  ],
  [
    "monetary range overflow",
    (c) => {
      c.body.amount = "1000000000000000.0000";
    },
  ],
  [
    "numeric revision",
    (c) => {
      c.expected[0].revision = 3;
    },
  ],
  [
    "counter overflow",
    (c) => {
      c.authority_epoch = "18446744073709551616";
    },
  ],
  [
    "invalid UTC date",
    (c) => {
      c.created_at = "2026-02-31T18:00:00.000Z";
    },
  ],
  [
    "duplicate dependency",
    (c) => {
      c.dependencies = [c.message_id, c.message_id];
    },
  ],
];
for (const [name, mutate] of invalidShapes)
  test(`reject ${name}`, () => {
    const c = structuredClone(messages.command);
    mutate(c);
    assert.throws(() => shape(schema, c));
  });
for (const [name, mutate] of [
  [
    "changed hash content",
    (m) => {
      m.command.body.amount = "99.0000";
    },
  ],
  [
    "foreign origin",
    (m) => {
      m.ack.branch_id = m.command.device_id;
    },
  ],
  [
    "wrong ACK",
    (m) => {
      m.ack.last_contiguous_sequence = "2";
    },
  ],
  [
    "wrong receipt resource revision",
    (m) => {
      m.receipt.resources[0].revision = "99";
    },
  ],
  [
    "wrong attachment digest",
    (m) => {
      m.file_ack.sha256 = "0".repeat(64);
    },
  ],
  [
    "wrong attachment size",
    (m) => {
      m.file_ack.bytes = "29";
    },
  ],
  [
    "incorrect cash amount with recomputed event hash",
    (m) => {
      m.event.body.cash_after = "250.0000";
      m.event.event_hash = digest(m.event, "event_hash");
      m.ack.last_event_hash = m.event.event_hash;
    },
  ],
  [
    "POS example without cash",
    (m) => {
      m.offline_claims.modules = ["pos"];
    },
  ],
  [
    "foreign payment in receipt",
    (m) => {
      m.receipt.resources.find((row) => row.type === "payment").id =
        m.command.device_id;
      m.receipt.result_hash = digest(m.receipt, "result_hash");
    },
  ],
  [
    "different quoted balance with recomputed event hash",
    (m) => {
      m.event.body.balance_before = "200.0100";
      m.event.body.balance_after = "100.0000";
      m.event.event_hash = digest(m.event, "event_hash");
      m.ack.last_event_hash = m.event.event_hash;
    },
  ],
  [
    "expired example lease",
    (m) => {
      m.offline_claims.not_after = m.command.created_at;
    },
  ],
])
  test(`reject inconsistent vector: ${name}`, () => {
    const m = structuredClone(messages);
    mutate(m);
    assert.throws(() => consistent(m));
  });
