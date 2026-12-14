# Microsoft Store distribution

The x64 MSIX Windows workflow builds the existing 1904 Desktop application and validates the package with MakeAppx. A build with no identity inputs produces a **packaging preview**. The preview has a temporary publisher identity and is unsigned. It is for package inspection.

## Bind the app reservation

1. In Microsoft Partner Center, create an app and reserve its display name. Use the registered organisation's own account. Confirm that the account is ready for Windows app submissions.
2. Open the app's **Product management → Product identity** page and copy the package identity name, package identity publisher string and publisher display name.
3. Run **1904 Desktop Store package** in GitHub Actions with those public identity values. Alternatively, set the corresponding repository Actions variables. The build will require all three values. Download the MSIX from the resulting artifact and check the manifest and checksum.
4. Upload the identity-bound package in Partner Center. Supply the required listing, privacy disclosures and any certification notes. The app uses the restricted `runFullTrust` capability for its Electron desktop process, SQLite persistence and Windows receipt printing. Describe these functions and provide a controlled test account and instructions for certification through Partner Center.
5. For an initial restricted test, choose a private audience if the app's Partner Center setup supports it. Add the test Microsoft accounts, submit for certification and use the Store listing link after Microsoft completes certification and distribution.

The Store signs the certified MSIX. The GitHub artifact is the input to that process. For existing pilot users, finish syncing pending cash sales before moving to a Store package. Check for pending or review sales in the original app because Windows can give the packaged app a separate data directory. The workflow does not migrate or erase those records.
