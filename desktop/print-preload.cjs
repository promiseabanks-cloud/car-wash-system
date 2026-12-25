const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('printDlg', {
  init: () => ipcRenderer.invoke('printdlg:init'),
  submit: value => ipcRenderer.invoke('printdlg:submit', value),
  cancel: () => ipcRenderer.invoke('printdlg:cancel'),
});
