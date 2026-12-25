const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('UpdateKey', { save: key => ipcRenderer.invoke('update:save-key', key) });
