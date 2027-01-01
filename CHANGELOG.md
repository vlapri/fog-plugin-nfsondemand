# Changelog

## 1.0.2 (2027-01-01)

- Fixed: the plugin's entries in FOG's side menu were the generic "List All Nfsondemands" and "Create New Nfsondemand", and both opened the Overview. The side menu now lists the plugin's own pages (Overview, Targets, Add a target, Storage nodes, Events, Settings, Guide) in the language chosen in Settings, and "Add a target" opens the form. FOG hides the entries a user may not open.

## 1.0.1 (2027-01-01)

- Fixed: the plugin's buttons did nothing in the browser (for example Save in Settings). FOG 1.8 cancels the native submit of every form, because its own pages post through JavaScript; the plugin now adds its own page script (`js/nfsondemand.js`) that posts its forms, the way FOG's own network pages do. Confirmation questions moved from `onsubmit` into that script.
- The installer copies the new `js` folder.

## 1.0.0 (2027-01-01)

- First version: NFS exports opened per client address for imaging tasks and closed after them, on this FOG server and on storage over SSH (Synology NAS, FOG storage nodes, Linux).
- Web UI: overview of open rules, targets, storage node mapping, modes (automatic, closed, open manually), event log, settings, built-in guide in English and Czech.
- Root helper with limits that only root can change, cleanup timer, installer and uninstaller.
- Setting for how often idle SSH targets are checked (each check is an SSH login the storage server may log).
- Presets export capture folders with `subtree_check`, as FOG's own exports do.
- Tested on FOG 1.8.1.1299 with a Performance Test and a capture, both on the FOG server's own disk and on a Synology NAS over SSH.
