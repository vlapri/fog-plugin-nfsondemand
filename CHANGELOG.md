# Changelog

## 1.0.0 (unreleased)

- First version: NFS exports opened per client address for imaging tasks and closed after them, on this FOG server and on storage over SSH (Synology NAS, FOG storage nodes, Linux).
- Web UI: overview of open rules, targets, storage node mapping, modes (automatic, closed, open manually), event log, settings, built-in guide in English and Czech.
- Root helper with limits that only root can change, cleanup timer, installer and uninstaller.
- Setting for how often idle SSH targets are checked (each check is an SSH login the storage server may log).
- Presets export capture folders with `subtree_check`, as FOG's own exports do.
- Tested on FOG 1.8.1.1299 with a Performance Test and a capture, both on the FOG server's own disk and on a Synology NAS over SSH.
