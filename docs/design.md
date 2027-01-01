# Design of NFS On Demand

## Goal

NFS exports of FOG image storage are closed by default. A rule is opened for one client address when that client starts an imaging task, with the least access the task needs, and closed after the task. Administrators see and control it in the FOG web UI. The web server can never widen it.

## Parts

| Part | Runs as | Does |
|---|---|---|
| Hook `NfsOnDemandOpen` (`HOST_INFO_EXPOSE`) | web server | calls `sudo -n fog-nfsondemand web open <REMOTE_ADDR> <taskId>` when FOS asks for its task |
| Pages `NfsOnDemandManagement` | web server | overview, targets, node mapping, modes, events, settings, guide; buttons call `fog-nfsondemand web ...` |
| Tables `nfsondemandTargets`, `nfsondemandNodes`, `nfsondemandSettings` | FOG database | configuration written by the pages |
| Root helper `/usr/local/sbin/fog-nfsondemand` | root | the only part that changes exports: locally with exportfs, or over SSH |
| `/etc/fog-nfsondemand/limits.conf` | root-owned file | allowed paths, client networks, export options, time limits |
| `fog-nfsondemand-cleanup.timer` | root, every 30 s | closes rules of finished tasks and ended manual openings, puts back missing rules, checks targets |

## Trust boundaries

The web server account (www-data) is treated as possibly compromised. It can write the FOG database, so the plugin's tables are untrusted input for the helper:

- The sudoers rule allows only `fog-nfsondemand web *`. Every argument is validated (IPv4, numbers, fingerprints).
- `open` is honoured only for a task that exists and is queued or running, whose type mounts NFS, whose storage node is mapped to an enabled target that is not closed, for an address inside the target's networks, equal to the task's boot address (unless switched off), and not already opened for another address of the same task.
- Paths must be listed in `limits.conf` (`allowed_ro_path`, `allowed_rw_path`). Client networks must lie inside `allowed_network`. Export options must match a whitelist (`no_root_squash` only if allowed). A local target always uses the exportfs from `limits.conf`, never a path from the database.
- SSH host, user and exportfs path are validated so they cannot become ssh options or shell code. The remote command is quoted. Host keys must be confirmed by fingerprint in the UI before the helper connects (`StrictHostKeyChecking=yes`, one known_hosts file per target).
- A manual opening is bounded by `max_manual_minutes`, read-only unless `allow_manual_rw`, and must lie inside the target's networks. Every rule dies after `max_rule_hours`.

What a compromised web server can still do: open read-only NFS for addresses in the allowed networks for a limited time through the manual mode (which an FOG administrator can do anyway), close rules (denial of service), and fake tasks in the database (again within the networks and paths). It cannot share other paths, other networks, or gain root.

## Access per task type

From the task type's kernel arguments: `type=up` and `mode=photorec` get read-write on the capture path; `type=down` (deploy, multicast, deploy debug) and `mode=perftest` get read-only on the image path. FOS mounts `<node path>/dev/` for a capture and `<node path>/` otherwise, so a capturing client never gets write access to finished images.

For a task without a storage node (Performance Test), the helper takes the master node of the primary storage group of the host's image, as FOG does.

## State and recovery

`/var/lib/fog-nfsondemand/state.json` lists the rules the helper opened (target, client, path, access, task, host, image, times) and the last check of each target, including the connection details needed to close its rules if the target is later removed. Runtime exports are lost when the storage server restarts or reloads its exports (`exportfs -ra`); the timer puts back the missing rules of running tasks. SSH targets without rules are checked only as often as the setting *Check idle SSH targets* says (every ten minutes by default, or never), because each login is logged on the storage server; an unreachable one every minute until it answers.

## Permanent exports

The helper reports exports of the target's paths that it did not open: to everyone (red), to networks (yellow), to single addresses (grey). On a local target it can comment out the lines open to everyone in `/etc/exports` and `/etc/exports.d/*.exports`, with a backup (button, or automatically with the setting *fix*). `restore-exports` undoes it; the uninstaller asks.

## Events

`/var/log/fog-nfsondemand/events.log` holds one JSON object per line with an event code (`opened`, `closed`, `refused`, `failed`, `reapplied`, `mode`, `health_ok`, `health_error`, `open_to_everyone`, `baseline_fixed`, `baseline_restored`, `key_created`, `hostkey_trusted`) and a reason code. The web UI translates the codes; the file stays in English so it can be shared in a forum post.

## Known limits

- NFS with AUTH_SYS trusts addresses; a client that takes over the address of the imaging client during a task gets the same access.
- An export is a folder: a deploying client can read every image in it.
- IPv4 only.
