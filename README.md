# NFS On Demand for FOG

*[Česky](README.cs.md)*

A plugin for [FOG Project](https://fogproject.org) 1.8 that keeps the NFS exports of your image storage **closed**, and opens them only for the IP address of a computer that runs an imaging task, only as much as the task needs, and only while it runs.

## Why

FOG's installer shares the image folder over NFS with everyone (`/images *(ro,...)` and `/images/dev *(rw,...)`), and storage NAS units are usually set up the same way. Anyone in the network can then mount the share, copy every image (licensed software, cached credentials, Wi-Fi keys, domain secrets) and write into the capture folder.

With the plugin:

| Task | Access, only for the computer that runs the task |
|---|---|
| Deploy, Multicast, Performance test | the image folder, read-only |
| Capture | the capture folder (`<image folder>/dev`), read-write |
| outside tasks | nothing: "access denied" |

## Features

- Works with the exports of **this FOG server** and of storage reached over **SSH**: Synology NAS, other FOG storage nodes, any Linux NFS server.
- Everything is set in the FOG web UI: targets, which storage node uses which target, modes, settings.
- **Overview** of what is open now: computer, task, image, access. Close a rule with one click.
- Modes per target: **Automatic**, **Closed** (nothing opens, even for tasks) and **Open manually** for a limited time.
- Warns about permanent exports that are open to everyone, and on this server can switch them off (with a backup), also after a FOG upgrade writes them again.
- **Event log** in the web UI: opened, closed, refused and why.
- A built-in **guide** in English and Czech. The UI is in English by default, with a Czech translation selectable in the settings. More languages are one file each.
- Security by design: the web server cannot change exports itself. A root helper checks every request against the FOG database (the task runs, it booted from this address) and against root-only limits (paths, networks, export options).

## Installation

Download the latest `nfsondemand-<version>.tar.gz` from the [Releases](https://github.com/vlapri/fog-plugin-nfsondemand/releases) page. Short version (the guide inside the plugin has every step, also for Synology):

```
tar xzf nfsondemand-*.tar.gz
sudo bash nfsondemand/server/install.sh
```

Then in FOG: **Plugin Management** > activate and install **nfsondemand**, open **NFS On Demand**, add a target, choose it for your storage nodes, test with one computer, and close the permanent exports.

The guide: [English](nfsondemand/guide/guide.en.md) · [Česky](nfsondemand/guide/guide.cs.md)

## Requirements

- FOG 1.8.1 or newer, on Linux with systemd.
- PHP command line with `pdo_mysql` and `posix`, `sudo`.
- For SSH targets: a user on the storage server allowed to run only `exportfs` through sudo.

## How it works

FOS asks FOG for its task (`service/hostinfo.php`) right before it mounts the image share. The plugin hooks into that answer (`HOST_INFO_EXPOSE`) and asks its root helper, through a sudo rule that allows nothing else, to run `exportfs -o ... <client-ip>:<path>` on the target. A systemd timer closes the rule about a minute after the task ends and puts back rules that a restart of the storage dropped. See [docs/design.md](docs/design.md).

## Limits

NFS trusts IP addresses. While a task runs, a computer that takes over the address of the imaging computer in the same network could mount the export too. A deploying computer can read every image in the image folder. Keep imaging networks apart from untrusted ones and allow NFS only from them in your firewall.

## Tests

```
php nfsondemand/server/tests/run-tests.php
```

## License

GPL-3.0-or-later, like FOG. Author: vlapri. Not affiliated with the FOG Project.
