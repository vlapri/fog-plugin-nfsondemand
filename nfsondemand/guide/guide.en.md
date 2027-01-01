# NFS On Demand for FOG

## What it does

FOG sends images to computers over NFS. The installer of FOG shares the image folder with **everyone**: any computer in your network can mount `/images`, copy every image (with its licensed software, saved passwords, Wi-Fi keys, domain secrets) and write into `/images/dev`. A storage NAS is usually set up the same way.

This plugin keeps the NFS exports closed. When a computer starts an imaging task, the plugin opens the export **only for the IP address of that computer** and only as much as the task needs:

| Task | Access |
|---|---|
| Deploy, Multicast, Deploy – debug, Performance test | the image folder, read-only |
| Capture, Capture – debug | the capture folder (`<image folder>/dev`), read-write |
| Recover (photorec) | the capture folder, read-write |

About a minute after the task ends, the rule is closed again. Other computers get "access denied", with or without a task.

It works with the NFS exports of **this FOG server** and of storage servers it reaches over **SSH**: a Synology NAS, another FOG storage node, any Linux NFS server.

## How it works

1. The computer boots the task. FOS (the Linux that runs the task) asks FOG for its task (`service/hostinfo.php`).
2. Just before FOG answers, the plugin asks its **root helper** `/usr/local/sbin/fog-nfsondemand` through sudo to open NFS for the address that asked.
3. The helper checks again: the task exists and runs, the computer booted it from this address, the address is in the client networks of the target, and everything stays inside the limits in `/etc/fog-nfsondemand/limits.conf`. Then it runs `exportfs -o ... <ip>:<path>` on the target, locally or over SSH.
4. FOS mounts the export and images the disk.
5. A timer runs the helper every 30 seconds. It closes the rules of finished tasks and puts back rules that a restart of the storage server dropped.

The web server itself never changes exports. Its sudoers rule allows only `fog-nfsondemand web ...`, and the helper refuses anything outside the limits that only root can change.

## Requirements

- FOG 1.8.1 or newer.
- On the FOG server: PHP command line with `pdo_mysql` and `posix`, `sudo`, `systemd`.
- For a target on this server: the NFS server (`nfs-kernel-server` or `nfs-utils`).
- For a target over SSH: a user on the storage server that may run **only** `exportfs` through sudo, and SSH from the FOG server to it.
- The computers must reach the storage with the same address they booted from (no NAT between them and FOG).

## Installation

1. Download the release and unpack it on the FOG server, for example into `/root/fog-plugin-nfsondemand`.
2. Install the server part as root:

```
sudo bash /root/fog-plugin-nfsondemand/nfsondemand/server/install.sh
```

   It installs the helper, the sudoers rule for the web server, the cleanup timer and log rotation, writes a first `/etc/fog-nfsondemand/limits.conf` and copies the web part to `/opt/fog/plugins/nfsondemand`. Running it again updates the helper and keeps your limits, keys and logs.

3. In the FOG web UI open **Plugin Management**, activate **nfsondemand**, then install it.
4. Open **NFS On Demand > Targets** and add a target (see the sections below).
5. On the page **Storage nodes** choose the target for each FOG storage node it serves.
6. Test with one computer: start a Performance Test or a deploy and watch the **Overview** and **Events** pages.
7. When it works, close the permanent exports that are open to everyone (see below). Until then the plugin adds rules, but everyone still has access through the old ones.

> You can also upload the plugin in Plugin Management. Then run the installer of the server part from the downloaded folder anyway: the plugin cannot install anything as root by itself.

## Check the limits

`/etc/fog-nfsondemand/limits.conf` is the fence around everything the web UI can set. Only root can change it, and nothing needs a restart afterwards.

| Setting | Meaning |
|---|---|
| `allowed_ro_path[]` | paths that may be shared read-only (the image folders) |
| `allowed_rw_path[]` | paths that may be shared read-write (the capture folders) |
| `allowed_network[]` | networks whose addresses may ever get a rule (private networks by default) |
| `allow_no_root_squash` | allow the export option `no_root_squash` (a Synology export usually needs it) |
| `allow_manual_rw` | allow opening read-write by hand (off by default) |
| `max_manual_minutes` | the longest manual opening |
| `max_rule_hours` | the longest life of any rule |

The installer fills the paths from your FOG storage nodes: the node path read-only and `<node path>/dev` read-write.

## Target: this FOG server

1. **Targets > Add a target**, kind **This FOG server**. The plugin fills the paths and the export options that FOG itself uses, and the networks of this server's network cards.
2. Check the **client networks**: add the networks of computers that reach FOG through a router.
3. On **Storage nodes** choose the target for the node whose address is this server (the node is marked *this server*).
4. Test with one computer.
5. Switch off FOG's own exports. The installer of FOG writes `/etc/exports.d/fog.exports` with `/images` and `/images/dev` open to everyone. The **Overview** shows them in red with the button **Switch these exports off**: it comments the lines out and keeps a backup of the file. In **Settings** you can let the helper do it by itself whenever the lines come back.

> Every FOG upgrade writes `/etc/exports.d/fog.exports` again. After an upgrade look at the Overview, or set **Exports open to everyone** in Settings to **Switch them off on this server by themselves**.

## Target: Synology NAS over SSH

On the NAS (DSM 7):

1. **Control Panel > User & Group**: create a user, for example `fognfs`, with a long random password, in the group **administrators** (DSM lets only administrators use sudo). Deny it every shared folder and application it does not need. Do **not** deny it the `homes` folder: sshd must read its `authorized_keys` there.
2. **Control Panel > Terminal & SNMP**: enable SSH. In **Security > Firewall** allow SSH only from the FOG server.
3. **Control Panel > User & Group > Advanced**: enable the user home service.
4. In FOG: **Targets > Add a target**, kind **Synology NAS over SSH**, host = the address of the NAS. On the target's page press **Show the key**: it creates the helper's key and shows a line for `authorized_keys`.
5. Log in to the NAS as an administrator and put the line in place (the home of `fognfs` is `/var/services/homes/fognfs`):

```
sudo -i
H=/var/services/homes/fognfs
mkdir -p $H/.ssh
cat > $H/.ssh/authorized_keys     # paste the line, then Ctrl+D
chown -R fognfs:users $H
chmod 700 $H $H/.ssh
chmod 600 $H/.ssh/authorized_keys
```

6. Allow `fognfs` to run only `exportfs` through sudo. DSM has no visudo, so check the file well:

```
which exportfs                      # DSM 7: /sbin/exportfs
echo 'fognfs ALL=(root) NOPASSWD: /sbin/exportfs' > /etc/sudoers.d/fognfs
chmod 440 /etc/sudoers.d/fognfs
sudo -l -U fognfs                   # must show /sbin/exportfs
```

   The path must be the same as **exportfs on the server** in the target's settings.

7. In FOG, on the target's page: **Load the host key**, compare the fingerprint with the NAS (`ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` on the NAS), **Trust**. Then **Test the connection**.
8. On **Storage nodes** choose the target for every node of the NAS. One NAS with an address in several networks is one target for all its nodes.
9. Test with one computer. Then remove the permanent rule in DSM: **Control Panel > Shared Folder > images > Edit > NFS Permissions**, delete the rule for `*` (or for whole networks).

> A big DSM update can remove `/etc/sudoers.d/fognfs`. The Overview then shows the target as unreachable ("sudo on … does not let fognfs run /sbin/exportfs"): put the file back.

DSM writes every SSH login to its connection log. A target with nothing open is checked every 10 minutes; **Settings > Check idle SSH targets** makes that less often, or never (then the target is contacted only for tasks).

The export options of the Synology preset (`async,no_wdelay,crossmnt,no_root_squash,insecure_locks,sec=sys`; for capture `subtree_check` instead of `crossmnt`, because `dev` is a folder inside the shared folder) match the DSM setting *Squash: No mapping*. Compare them with what `exportfs -v` showed for your old DSM rule and adjust them if your rule was different.

## Target: another Linux server or FOG storage node over SSH

1. Create a user for the helper, for example `fognfs`, without a password: `useradd -m -s /bin/sh fognfs`.
2. Allow it only exportfs through sudo, with `visudo -f /etc/sudoers.d/fognfs`:

```
fognfs ALL=(root) NOPASSWD: /usr/sbin/exportfs
```

3. In FOG add the target (kind **Another FOG storage node** or **Another Linux NFS server**), press **Show the key** and put the line into `/home/fognfs/.ssh/authorized_keys` (directory 700, file 600, owned by `fognfs`).
4. **Load the host key**, compare, **Trust**, **Test the connection**.
5. Check the export options: `anonuid` and `anongid` must be the owner of the image folder on that server.
6. Choose the target on **Storage nodes**, test, then remove the permanent exports open to everyone from `/etc/exports` or `/etc/exports.d` on that server and run `exportfs -ra`.

## Storage nodes

Every FOG storage node uses one target, or none. A node without a target is not managed: the plugin opens nothing for its tasks, so those tasks work only if the node's exports are open some other way.

The node's path in FOG must be the target's image folder. The page warns when they differ.

## Modes

Each target has a mode, set on the Overview:

- **Automatic**: NFS opens for each imaging task and closes after it. The normal mode.
- **Close**: nothing opens, not even for tasks. What is open closes at once. For maintenance or when something looks wrong. Tasks that use the target fail to mount until you switch back.
- **Open manually**: one address or network gets read-only access for a limited time (read-write only if `allow_manual_rw = yes`). Tasks keep working. When the time is up, the target goes back to Automatic by itself.

The Overview also lists every open rule with its computer, task and image. **Close** ends one rule at once.

## Security

What the plugin protects:

- Outside tasks nobody can mount the images.
- During a task only the computer that runs it gets access, and only to what the task needs: a deploy reads, a capture writes only into the capture folder.
- The web server account cannot use the plugin to share anything else: it may only ask the helper, and the helper allows only the paths, networks and options in `limits.conf`.
- The helper reaches SSH targets with its own key. The key works only from the FOG server (`from=`), and the user on the target may only run exportfs.

What it cannot do:

- NFS trusts IP addresses. While a task runs, another computer that takes over the address of the imaging computer in the same network could mount the export too. Keep imaging networks apart from untrusted ones where you can.
- A deploying computer can read every image in the image folder, not just its own: an NFS export is a folder.
- It does not replace a firewall. Allow NFS to the storage only from the networks of your computers.

## Checking and troubleshooting

- `sudo fog-nfsondemand doctor` checks the installation and every target.
- The **Events** page shows what the plugin did and why it refused. The file is `/var/log/fog-nfsondemand/events.log`.
- Failures of the hook are also in the FOG fault log (FOG > Log Viewer, *faults*).

| Problem | What to do |
|---|---|
| FOS stops with "mount: ... access denied by server" | See Events: was the rule opened, refused or failed? Is the node mapped to a target? |
| Refused: the address is outside the client networks | Add the computer's network to the target's client networks. |
| Refused: the task booted from another address | The computer changed its address between booting and FOS (DHCP). Give it a fixed lease, or switch off **Boot address**. |
| Failed: sudo: a password is required | The sudoers rule on the target is missing or has another exportfs path. |
| Failed: Host key verification failed | The target's host key changed: load it again, compare, trust. |
| Refused: the path is not allowed by limits.conf | Add the path to `limits.conf` as root, or correct the target. |
| The Overview says the last check was long ago | `systemctl status fog-nfsondemand-cleanup.timer` |

## After a FOG upgrade

- FOG writes `/etc/exports.d/fog.exports` again: switch the exports off again (the Overview shows them), or let the helper do it (Settings).
- The plugin lives in `/opt/fog/plugins/nfsondemand`, outside the web folder, so the upgrade keeps it. Check in Plugin Management that it is still active and installed.

## Uninstalling

1. As root: `sudo bash /opt/fog/plugins/nfsondemand/server/uninstall.sh --restore-exports` (or `--keep-exports-off`). It closes every rule first. With `--restore-exports` it puts back the exports of this server that it switched off, so FOG can deploy as before. `--purge` removes also the limits, keys and logs.
2. Put back the permanent NFS rules on your SSH targets if you want the old behaviour.
3. In FOG: Plugin Management, remove the plugin.

## Files

| Path | What |
|---|---|
| `/usr/local/sbin/fog-nfsondemand` | the root helper |
| `/etc/fog-nfsondemand/limits.conf` | the limits (root only) |
| `/etc/fog-nfsondemand/keys/` | SSH keys of the targets (root only) |
| `/etc/fog-nfsondemand/known_hosts/` | trusted host keys of the targets |
| `/etc/sudoers.d/fog-nfsondemand` | the web server may call the helper |
| `/var/lib/fog-nfsondemand/state.json` | open rules and the last check of each target |
| `/var/log/fog-nfsondemand/events.log` | the event log |
| `fog-nfsondemand-cleanup.timer` | the cleanup every 30 seconds |
