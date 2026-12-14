# 1904 Desktop

This first Windows pilot opens the existing staff Counter when connected. After an authorised cashier opens the Counter online, it caches that site's current Counter form, menu, photos and tax settings. Offline mode renders the captured form with the existing 1904 Counter script and stylesheet. A small desktop status strip identifies the offline workflow.

## Build on Windows

Use Node and npm on Windows. From this directory in the 1904 Core checkout run `npm install`, then `npm start`. The prepare script reads the parent repository's Counter assets and checks its patch anchors. Run `npm test` for the SQLite and transport simulations. Run `npm run dist` to build the Windows installer for internal testing. The installer needs signing before general distribution.

## First pilot

1. Sign in through the live Counter. Wait for the menu cache to populate and select the XP-80 from the Counter menu.
2. In a staging account, disconnect the internet and select **Open offline cash Counter**. Ring up one cash sale and verify its two separate receipt jobs. Check Windows driver's paper and cutter settings on the actual printer.
3. Restart the PC, reopen offline mode and reprint the last saved receipt if needed.
4. Reconnect and open **Online Counter** to refresh the cashier's session and reconcile. Confirm one entry in the central ledger. Replay the request in a controlled test and check the count is still one.
5. Test a rejected upload with a changed product. Review the local transaction using the offline reference before entering any adjustment in Finance.

The pilot uses the existing `oc19` authenticated Quick Cash protocol on the staff site. The central ledger still owns reconciliation. The database uses SQLite WAL with full synchronous commits. Cached cashier details and transaction payloads use Windows credential protection. The authorised Windows profile can operate offline until the cached cashier session expires. Lock offline access from the Counter menu when handing over a shared machine. Live staff sign-in remains in the web session, and the desktop does not connect directly to MySQL.

The pilot covers catalog browsing, cart, optional customer first name, verified local cash totals, saving, receipt reprint and sync. Existing online-only behaviour remains in the hosted Counter. The offline path needs parked orders, dining selection, waiter attribution, queue review UI, and local customer and kitchen displays before rollout. Wallet, verified payments, Chowdeck and GoKada require connectivity and their own integration work. The current Quick Cash server can reject sales when availability or prices change during an outage. Those originals stay in the local review state. Extending the server to reconcile a versioned catalog without repricing completed transactions is the next synchronization milestone.

Track changes under `desktop/` in the 1904 Core repository. Use the repository handover and release notes for production changes.

The Windows app opens maximized. Use **Counter → Full screen** or F11 to hide the Windows title bar. **Counter → Load timing** shows time to first response and time to page readiness for the most recent online screen. The installer banner is hidden only in the Windows shell.
