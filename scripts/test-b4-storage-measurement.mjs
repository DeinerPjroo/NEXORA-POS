import assert from "node:assert/strict";
import {
  allocatedTreeBytes,
  storageFailure,
} from "./lib/b4-storage-measurement.mjs";

const file = {
  name: "transient-ddl.ibd",
  isDirectory: () => false,
  isSymbolicLink: () => false,
};
assert.equal(
  allocatedTreeBytes("fixture", {
    readdirSync: () => [file],
    statSync: () => ({ size: 4097 }),
  }),
  8192,
);
let captured;
try {
  allocatedTreeBytes("fixture", {
    readdirSync: () => [file],
    statSync: () => {
      throw Object.assign(new Error("PRIVATE PATH AND SECRET"), {
        code: "ENOENT",
      });
    },
  });
} catch (error) {
  captured = error;
}
assert.equal(storageFailure(captured).reason, "storage_measurement_error");
assert.equal(storageFailure(captured).error_code, "ENOENT");
assert.equal(
  storageFailure(new Error("Login diagnostic storage rejected")).reason,
  "storage_limit",
);
assert(!JSON.stringify(storageFailure(captured)).includes("PRIVATE"));
assert.throws(() =>
  allocatedTreeBytes("fixture", {
    readdirSync: () => [{ ...file, isSymbolicLink: () => true }],
    statSync: () => ({ size: 0 }),
  }),
);
console.log(
  JSON.stringify({
    passed: 5,
    sql_connections: 0,
    real_retries: 0,
    missing_file_remains_fail_closed: true,
  }),
);
