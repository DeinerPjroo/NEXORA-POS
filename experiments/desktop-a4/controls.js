try {
  Function("return true")();
  document.documentElement.dataset.a4EvalBlocked = "false";
} catch {
  document.documentElement.dataset.a4EvalBlocked = "true";
}
const button = document.createElement("button");
button.textContent = "A4 · Datos ficticios · Impresoras";
button.style.cssText =
  "position:fixed;bottom:2px;right:6px;z-index:10000;background:#1769CB;color:white;border:0;border-radius:8px;padding:7px 12px;font:12px system-ui";
button.onclick = async () => {
  const dialog = document.createElement("dialog");
  dialog.style.cssText =
    "border:1px solid #1769CB;border-radius:16px;max-width:560px;width:90%;padding:24px;font:16px system-ui;color:#12243d";
  const title = document.createElement("h2");
  title.textContent = "Laboratorio de impresión · A4";
  dialog.append(title);
  const notice = document.createElement("p");
  notice.textContent =
    "Salida a archivo sintético. No se envía papel ni se abre un cajón real.";
  dialog.append(notice);
  const select = document.createElement("select");
  select.setAttribute("aria-label", "Impresora de laboratorio");
  select.style.cssText = "width:100%;padding:12px";
  const file = document.createElement("option");
  file.value = "file";
  file.textContent = "Archivo simulado (sin envío al sistema)";
  select.append(file);
  dialog.append(select);
  try {
    for (const p of await fetch("/lab/printers").then((r) => r.json())) {
      const option = document.createElement("option");
      option.textContent = p.Name + " · solo consulta";
      select.append(option);
    }
  } catch {
    notice.textContent += " No se pudo enumerar Windows.";
  }
  const output = document.createElement("p");
  output.setAttribute("role", "status");
  dialog.append(output);
  select.value = localStorage.getItem("nexora.a4.printer") ?? "file";
  select.onchange = () => {
    localStorage.setItem("nexora.a4.printer", select.value);
    output.textContent =
      "Preferencia guardada en este perfil. Las pruebas siempre generan archivos.";
  };
  for (const paper of [58, 80])
    for (const kind of ["receipt", "kitchen", "drawer"]) {
      const b = document.createElement("button");
      b.textContent = `Simular ${kind} ${paper} mm`;
      b.style.cssText =
        "margin:6px;padding:12px;background:#eaf3ff;border:1px solid #1769CB;border-radius:8px";
      b.onclick = async () => {
        const response = await fetch("/lab/print", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ key: crypto.randomUUID(), kind, paper }),
        });
        const result = await response.json();
        output.textContent = response.ok
          ? "Archivo generado · no confirma impresión física"
          : result.message;
      };
      dialog.append(b);
    }
  const close = document.createElement("button");
  close.textContent = "Cerrar laboratorio";
  close.onclick = () => {
    dialog.close();
    dialog.remove();
  };
  dialog.append(close);
  document.body.append(dialog);
  dialog.showModal();
};
document.body.append(button);
