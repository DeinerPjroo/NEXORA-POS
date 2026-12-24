const $ = (id) => document.getElementById(id),
  notice = (text) => {
    $("notice").textContent = text;
  },
  labels = {
    issued: "Código sin usar",
    pending: "Por aprobar",
    approved: "Aprobado",
    claimed: "Vinculado",
    denied: "Rechazado",
    revoked: "Revocado",
  };
let admin = false,
  inviteKey = null,
  claim = null,
  socket = null,
  delay = 1000,
  reconnectTimer = null,
  socketTimer = null,
  realtimeEnabled = false,
  realtimeHalted = false,
  lastHeartbeat = 0,
  descriptor = null;
async function api(path, body) {
  if (body) {
    const r = await fetch("/sanctum/csrf-cookie", {
      credentials: "same-origin",
    });
    if (!r.ok) throw Error("No se pudo preparar una sesión segura.");
  }
  const token = document.cookie
    .split("; ")
    .find((v) => v.startsWith("XSRF-TOKEN="))
    ?.slice(11);
  const response = await fetch("/api/v1/" + path, {
    method: body ? "POST" : "GET",
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      ...(body
        ? {
            "Content-Type": "application/json",
            "X-XSRF-TOKEN": decodeURIComponent(token ?? ""),
          }
        : {}),
    },
    ...(body ? { body: JSON.stringify(body) } : {}),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    if (admin && [401, 403, 423].includes(response.status)) {
      admin = false;
      $("manager").hidden = true;
      $("local-identity-panel").hidden = true;
      $("enrollment-approval").close();
      $("enrollment-decide").reset();
    }
    const error = Error(
      data.message ??
        "Acceso no disponible. Actualiza tu sesión o solicita otro código.",
    );
    error.status = response.status;
    throw error;
  }
  return data;
}
async function action(button, fn) {
  button.disabled = true;
  try {
    await fn();
  } catch (e) {
    notice(e.message);
  } finally {
    button.disabled = false;
  }
}
function element(tag, text, className) {
  const e = document.createElement(tag);
  e.textContent = text;
  if (className) e.className = className;
  return e;
}
async function manager() {
  if (!admin) return;
  const data = await api("local-network/manage");
  $("devices").replaceChildren();
  for (const row of data.links) {
    const box = element("article", "", "device");
    box.append(
      element("span", labels[row.state] ?? row.state, "status " + row.state),
      element("strong", row.name ?? "Vínculo temporal"),
    );
    if (row.verification) box.append(element("code", row.verification));
    box.append(
      element(
        "span",
        row.last_seen_at
          ? "Última conexión: " + new Date(row.last_seen_at).toLocaleString()
          : "Sin conexión registrada",
        "hint",
      ),
    );
    for (const [name, cmd] of row.state === "pending"
      ? [
          ["Aprobar", "approve"],
          ["Rechazar", "deny"],
        ]
      : ["issued", "approved", "claimed"].includes(row.state)
        ? [["Revocar", "revoke"]]
        : []) {
      const button = element("button", name),
        key = crypto.randomUUID();
      button.onclick = () =>
        action(button, async () => {
          if (
            !confirm(
              cmd === "approve"
                ? "¿Autorizar este dispositivo? Sus permisos dependerán del usuario."
                : "¿Revocar esta vinculación?",
            )
          )
            return;
          await api("local-network/change", {
            id: row.public_id,
            revision: row.revision,
            action: cmd,
            idempotency_key: key,
          });
          await manager();
        });
      box.append(button);
    }
    $("devices").append(box);
  }
  $("events").replaceChildren(
    ...(data.events ?? [])
      .slice(0, 30)
      .map((e) =>
        element("p", new Date(e.created_at).toLocaleString() + " · " + e.kind),
      ),
  );
}
function closeRealtimeSocket() {
  clearTimeout(reconnectTimer);
  clearTimeout(socketTimer);
  reconnectTimer = null;
  socketTimer = null;
  const previous = socket;
  socket = null;
  if (previous) {
    previous.onopen =
      previous.onmessage =
      previous.onerror =
      previous.onclose =
        null;
    previous.close();
  }
}
function stopRealtime() {
  realtimeEnabled = false;
  closeRealtimeSocket();
}
function connectRealtime() {
  if (!realtimeEnabled || realtimeHalted) return;
  closeRealtimeSocket();
  if (navigator.onLine === false) {
    $("connection").textContent = "Conexión perdida · reintentando";
    return;
  }
  const current = new WebSocket("wss://" + location.host + "/lan/events");
  socket = current;
  const failed = (terminal = false) => {
    if (socket !== current || !realtimeEnabled) return;
    closeRealtimeSocket();
    realtimeHalted = terminal;
    $("connection").textContent = terminal
      ? "Vinculación o sesión no disponible"
      : "Conexión perdida · reintentando";
    if (!terminal) {
      delay = Math.min(delay * 2, 30000);
      reconnectTimer = setTimeout(connectRealtime, delay);
    }
  };
  const watchdog = (milliseconds) => {
    clearTimeout(socketTimer);
    socketTimer = setTimeout(() => failed(), milliseconds);
  };
  watchdog(15000);
  current.onopen = () => {
    if (socket !== current) return;
    delay = 1000;
    lastHeartbeat = Date.now();
    $("connection").textContent = "Conexión segura disponible";
    watchdog(25000);
  };
  current.onmessage = (e) => {
    if (socket !== current) return;
    let message;
    try {
      message = JSON.parse(e.data);
    } catch {
      return;
    }
    if (message.type === "transport.alive") {
      lastHeartbeat = Date.now();
      $("connection").textContent = "En línea · conexión verificada";
      watchdog(25000);
    }
  };
  current.onerror = () => failed();
  current.onclose = (e) => failed(e.code === 4003 || e.code === 1008);
}
function realtime() {
  realtimeEnabled = true;
  realtimeHalted = false;
  connectRealtime();
}
window.addEventListener("offline", () => {
  if (!realtimeEnabled || realtimeHalted) return;
  closeRealtimeSocket();
  $("connection").textContent = "Conexión perdida · reintentando";
});
window.addEventListener("online", connectRealtime);
document.addEventListener("visibilitychange", () => {
  if (
    document.visibilityState === "visible" &&
    realtimeEnabled &&
    !realtimeHalted &&
    (!socket ||
      socket.readyState !== WebSocket.OPEN ||
      Date.now() - lastHeartbeat > 25000)
  ) {
    connectRealtime();
  }
});
async function session() {
  try {
    const me = await api("auth/me");
    $("login").hidden = true;
    $("logout").hidden = false;
    admin = me.permissions.includes("branches.manage");
    $("manager").hidden = !admin;
    if (admin) await manager();
    try {
      await api("local-network/whoami");
      realtime();
    } catch {
      $("connection").textContent =
        "Sesión activa · dispositivo pendiente de vincular";
    }
  } catch {
    $("login").hidden = false;
  }
}
$("login-form").onsubmit = (e) => {
  e.preventDefault();
  action(e.submitter, async () => {
    const f = new FormData(e.target),
      r = await api("auth/login", {
        email: f.get("email"),
        password: f.get("password"),
      });
    e.target.reset();
    if (r.mfa_required) {
      $("mfa-form").hidden = false;
      $("login-form").hidden = true;
      notice("Confirma el segundo factor de tu cuenta.");
    } else await session();
  });
};
$("mfa-form").onsubmit = (e) => {
  e.preventDefault();
  action(e.submitter, async () => {
    await api("auth/mfa/challenge", {
      method: new FormData(e.target).get("method"),
      credential: new FormData(e.target).get("credential"),
    });
    e.target.reset();
    $("mfa-form").hidden = true;
    await session();
  });
};
$("new-code").onclick = (e) =>
  action(e.target, async () => {
    inviteKey ??= crypto.randomUUID();
    const r = await api("local-network/invites", {
      idempotency_key: inviteKey,
    });
    inviteKey = null;
    $("invite").hidden = false;
    $("qr").src = r.qr;
    $("invite-link").href = r.url;
    $("expires").textContent =
      "Vence: " + new Date(r.expires_at).toLocaleTimeString();
    await manager();
  });
const fragment = new URLSearchParams(location.hash.slice(1));
let invitation = null;
const expectedFingerprint = fragment.get("ca");
if (fragment.has("invite")) {
  invitation = {
    id: fragment.get("invite"),
    installation: fragment.get("installation"),
    secret: fragment.get("secret"),
  };
  history.replaceState(null, "", location.pathname);
  $("pair").hidden = false;
  notice(
    "Compara la huella del servidor con la entregada por el administrador antes de continuar.",
  );
}
try {
  claim = JSON.parse(sessionStorage.getItem("nx-local-claim"));
  if (claim && new Date(claim.expires_at) <= new Date()) {
    claim = null;
    sessionStorage.removeItem("nx-local-claim");
  }
} catch {}
async function poll() {
  if (!claim) return;
  try {
    const r = await api("local-network/status", {
      id: claim.id,
      installation: claim.installation,
      claim_secret: claim.claim_secret,
    });
    $("pair-state").replaceChildren(
      element("p", labels[r.state] ?? r.state),
      element("strong", claim.verification),
    );
    if (r.state === "approved") {
      await api("local-network/complete", {
        id: claim.id,
        installation: claim.installation,
        claim_secret: claim.claim_secret,
      });
      claim = null;
      sessionStorage.removeItem("nx-local-claim");
      notice(
        "Dispositivo vinculado. Inicia sesión para trabajar con tus permisos.",
      );
      await session();
      return;
    }
    if (["revoked", "denied", "claimed"].includes(r.state)) {
      notice(
        r.state === "claimed"
          ? "La credencial ya fue entregada. Si falta la cookie, solicita un vínculo nuevo."
          : "Vinculación rechazada o revocada.",
      );
      return;
    }
    setTimeout(poll, 5000);
  } catch (e) {
    notice(e.message);
    $("connection").textContent = "Sin conexión o solicitud no disponible";
    setTimeout(poll, 10000);
  }
}
let draft = null;
try {
  draft = JSON.parse(sessionStorage.getItem("nx-local-draft"));
  if (draft && Date.now() - draft.created > 300000) {
    draft = null;
    sessionStorage.removeItem("nx-local-draft");
  }
} catch {}
$("pair-form").onsubmit = (e) => {
  e.preventDefault();
  action(e.submitter ?? e.target.querySelector("button"), async () => {
    if (
      expectedFingerprint &&
      descriptor &&
      expectedFingerprint !== descriptor.fingerprint
    )
      throw Error(
        "La huella no coincide. Solicita al administrador un nuevo enlace verificado.",
      );
    if (!descriptor)
      throw Error("Espera a verificar la identidad del servidor.");
    if ((invitation ?? draft)?.installation !== descriptor.installation)
      throw Error(
        "El código pertenece a otra instalación. Solicita uno nuevo.",
      );
    if (!invitation && !draft) throw Error("Escanea un código temporal nuevo.");
    draft ??= {
      ...invitation,
      request_key: crypto.randomUUID(),
      device_uuid: crypto.randomUUID(),
      name: new FormData(e.target).get("name"),
      created: Date.now(),
    };
    sessionStorage.setItem("nx-local-draft", JSON.stringify(draft));
    const { created, ...payload } = draft;
    const r = await api("local-network/request", payload);
    claim = { ...r, installation: draft.installation };
    sessionStorage.setItem("nx-local-claim", JSON.stringify(claim));
    sessionStorage.removeItem("nx-local-draft");
    draft = null;
    invitation = null;
    $("pair-form").hidden = true;
    poll();
  });
};
$("logout").onclick = (e) =>
  action(e.target, async () => {
    await api("auth/logout", {});
    admin = false;
    stopRealtime();
    $("manager").hidden = true;
    $("local-identity-panel").hidden = true;
    $("enrollment-approval").close();
    $("enrollment-decide").reset();
    $("login").hidden = false;
    $("login-form").hidden = false;
    $("logout").hidden = true;
    notice(
      "Sesión cerrada. La vinculación del dispositivo se conserva por separado.",
    );
  });
fetch("/_nexora/network")
  .then((r) => r.json())
  .then((r) => {
    descriptor = r;
    $("server").textContent =
      "HTTPS · " +
      r.addresses.join(" · ") +
      " · Certificado hasta " +
      new Date(r.expiresAt).toLocaleDateString();
    $("fingerprint").textContent = r.fingerprint;
    $("connection").textContent = "Servidor HTTPS disponible";
  })
  .catch(() => {
    $("connection").textContent = "Servidor no disponible";
  });
session();
if (claim) {
  $("pair").hidden = false;
  $("pair-form").hidden = true;
  poll();
}
setInterval(() => {
  if (admin) manager().catch((e) => notice(e.message));
}, 10000);

async function localReceipts() {
  if (!admin || !descriptor?.localIdentity) return;
  $("local-identity-panel").hidden = false;
  try {
    const r = await api("local-network/provisioning");
    $("local-receipts").replaceChildren(
      ...r.data.map((v) => {
        const box = element("article", "", "device");
        box.append(
          element("strong", v.employee ?? "Empleado"),
          element(
            "span",
            {
              pending: "Pendiente de confirmar",
              confirmed: "Confirmado",
              revoked: "Revocado",
              expired: "Vencido",
              superseded: "Revision anterior",
              reauthorization_required: "Requiere reautorizacion",
              unavailable: "No disponible",
            }[v.state] ?? v.state,
          ),
          element("span", v.role ?? "Rol no disponible"),
          element("span", "Revision " + (v.current_revision ?? 0)),
          element(
            "span",
            v.confirmed_at
              ? "Confirmacion: " + v.confirmed_at
              : "Recepcion pendiente",
          ),
        );
        return box;
      }),
    );
  } catch (e) {
    $("local-receipts").replaceChildren(element("p", e.message));
  }
}
$("refresh-local").onclick = (e) => action(e.target, localReceipts);
setInterval(() => {
  if (admin && descriptor?.localIdentity) void localReceipts();
}, 5000);
let enrollmentDraft = JSON.parse(
  sessionStorage.getItem("nx-local-enrollment") ?? "null",
);
let approvalDraft = null;
const enrollmentLabels = {
  pending: "Pendiente de identidad y aprobacion",
  approved: "Aprobado · configura tus credenciales",
  completed: "Completado · requiere nueva autorizacion operativa",
  expired: "Vencido · solicita asistencia de nuevo",
  revoked: "Revocado",
};
async function enrollmentStatus() {
  if (!enrollmentDraft || !descriptor?.localIdentity) return;
  const v = await api("local-network/enrollment/status", {
    id: enrollmentDraft.id,
    claim_secret: enrollmentDraft.claim_secret,
  });
  $("enrollment-state").textContent =
    (enrollmentLabels[v.state] ?? v.state) + " · Vence: " + v.expires_at;
  $("enrollment-complete").hidden = v.state !== "approved";
  $("enrollment-password").hidden = !["enroll", "password"].includes(
    enrollmentDraft.purpose,
  );
  $("enrollment-pin").hidden = !["enroll", "pin"].includes(
    enrollmentDraft.purpose,
  );
  if (["completed", "expired", "revoked"].includes(v.state)) {
    enrollmentDraft = null;
    sessionStorage.removeItem("nx-local-enrollment");
    $("enrollment-complete").reset();
  }
}
$("enrollment-request").onsubmit = (e) => {
  e.preventDefault();
  action(e.submitter, async () => {
    const f = new FormData(e.target);
    if (!enrollmentDraft) {
      const bytes = crypto.getRandomValues(new Uint8Array(32));
      enrollmentDraft = {
        id: crypto.randomUUID(),
        email: f.get("email"),
        purpose: f.get("purpose"),
        claim_secret: Array.from(bytes, (b) =>
          b.toString(16).padStart(2, "0"),
        ).join(""),
      };
      sessionStorage.setItem(
        "nx-local-enrollment",
        JSON.stringify(enrollmentDraft),
      );
    }
    try {
      await api("local-network/enrollment/request", enrollmentDraft);
    } catch (error) {
      if (
        error.status >= 400 &&
        error.status < 500 &&
        ![408, 429].includes(error.status)
      ) {
        enrollmentDraft = null;
        sessionStorage.removeItem("nx-local-enrollment");
      }
      throw error;
    }
    await enrollmentStatus();
    notice(
      "Solicitud registrada. Pide al administrador que compruebe tu identidad.",
    );
  });
};
$("enrollment-complete").onsubmit = (e) => {
  e.preventDefault();
  action(e.submitter, async () => {
    if (!enrollmentDraft) throw Error("Solicita asistencia primero.");
    const f = new FormData(e.target);
    const body = {
      id: enrollmentDraft.id,
      claim_secret: enrollmentDraft.claim_secret,
      method: f.get("method"),
    };
    for (const key of ["current_password", "password", "pin", "credential"])
      if (f.get(key)) body[key] = f.get(key);
    await api("local-network/enrollment/complete", body);
    e.target.reset();
    await enrollmentStatus();
    notice(
      "Credenciales confirmadas. Las sesiones anteriores se invalidaron. Solicita al administrador una nueva autorizacion operativa.",
    );
  });
};
async function enrollmentList() {
  if (!admin || !descriptor?.localIdentity) return;
  const response = await api("local-network/enrollment");
  $("enrollment-list").replaceChildren(
    ...response.data.map((v) => {
      const box = element("article", "", "device");
      box.append(
        element("strong", v.employee),
        element("span", v.device),
        element("span", v.purpose),
        element("span", enrollmentLabels[v.state] ?? v.state),
        element("span", "Vence: " + v.expires_at),
      );
      if (["pending", "approved"].includes(v.state)) {
        const button = element("button", "Revisar identidad");
        button.onclick = () => {
          approvalDraft = { id: v.id, operation_uuid: crypto.randomUUID() };
          $("enrollment-decide").reset();
          $("approval-employee").textContent =
            v.employee + " · " + v.device + " · " + v.purpose;
          $("enrollment-approval").showModal();
        };
        box.append(button);
      }
      return box;
    }),
  );
}
$("enrollment-decide").onsubmit = (e) => {
  e.preventDefault();
  action(e.submitter, async () => {
    const f = new FormData(e.target);
    await api("local-network/enrollment/decide", {
      ...approvalDraft,
      action: f.get("action"),
      identity_confirmed: f.get("identity_confirmed") === "on",
      current_password: f.get("current_password"),
      method: f.get("method"),
      credential: f.get("credential") || null,
    });
    e.target.reset();
    $("enrollment-approval").close();
    approvalDraft = null;
    await enrollmentList();
  });
};
$("cancel-enrollment-approval").onclick = () => {
  $("enrollment-approval").close();
  $("enrollment-decide").reset();
  approvalDraft = null;
};
$("enrollment-approval").addEventListener("cancel", () => {
  $("enrollment-decide").reset();
  approvalDraft = null;
});
$("refresh-enrollments").onclick = (e) => action(e.target, enrollmentList);
setInterval(() => {
  if (!descriptor?.localIdentity) return;
  $("employee-assistance").hidden = false;
  if (enrollmentDraft) enrollmentStatus().catch((e) => notice(e.message));
  if (admin && !$("enrollment-approval").open)
    enrollmentList().catch((e) => {
      $("enrollment-list").textContent = e.message;
    });
}, 5000);
