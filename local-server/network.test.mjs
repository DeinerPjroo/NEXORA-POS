import { test } from "node:test";
import assert from "node:assert/strict";
import {
  interfaces,
  selectAddresses,
  records,
  privateIPv4,
} from "./network.mjs";
const id = "11111111-1111-4111-8111-111111111111",
  item = (address) => ({ address, family: "IPv4", internal: false });
test("explicit NICs, DHCP address change model, no wildcard/public fallback", () => {
  const old = {
    WiFi: [item("192.168.1.7")],
    Virtual: [item("10.0.0.1")],
    Public: [item("8.8.8.8")],
  };
  assert.deepEqual(selectAddresses({ interfaces: ["WiFi"] }, old), [
    "192.168.1.7",
  ]);
  assert.deepEqual(
    selectAddresses(
      { interfaces: ["WiFi"] },
      { ...old, WiFi: [item("192.168.1.8")] },
    ),
    ["192.168.1.8"],
  );
  assert.throws(() => selectAddresses({ interfaces: ["Removed"] }, old));
  assert.equal(interfaces(old).length, 2);
  for (const ip of [
    "0.0.0.0",
    "8.8.8.8",
    "192.168.1.999",
    "172.32.0.1",
    "169.254.1.1",
  ])
    assert.equal(privateIPv4(ip), false);
});
test("DNS-SD records identify installations but expose no secrets or other NICs", () => {
  const p = { installation: id, http: 5445, network: { port: 5445 } },
    r = records(p, "192.168.1.7");
  assert.deepEqual(
    r.filter((v) => v.type === "A").map((v) => v.data),
    ["192.168.1.7"],
  );
  assert.equal(r.find((v) => v.type === "PTR").name, "_nexora._tcp.local");
  assert.equal(r.find((v) => v.type === "SRV").data.port, 5445);
  assert.notEqual(
    records({ ...p, installation: crypto.randomUUID() }, "192.168.1.7")[0].data,
    r[0].data,
  );
  assert.ok(!JSON.stringify(r).match(/password|secret|tenant|branch|Louis/i));
  assert.ok(records(p, "192.168.1.7", 0).every((v) => v.ttl === 0));
});
