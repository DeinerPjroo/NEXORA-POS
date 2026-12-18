const { contextBridge, ipcRenderer } = require("electron");
contextBridge.exposeInMainWorld(
  "nexoraLab",
  Object.freeze({
    info: () => ipcRenderer.invoke("a4:info"),
    printers: () => ipcRenderer.invoke("a4:printers"),
  }),
);
