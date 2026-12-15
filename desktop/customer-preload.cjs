const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('CustomerScreen', {
  onView: fn => { ipcRenderer.on('screen:view', (_e, view) => fn(view)); ipcRenderer.send('screen:ready'); },
});
