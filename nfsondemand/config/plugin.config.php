<?php
/**
 * NFS On Demand for FOG: plugin configuration.
 *
 * FOG shares its images over NFS, and its default exports are open to
 * everyone. This plugin keeps them closed and opens them only for the IP
 * address of a computer that runs an imaging task: read-only for a deploy,
 * read-write (the capture folder only) for a capture. It works with this FOG
 * server and with storage reached over SSH (a Synology NAS, a Linux server,
 * another FOG storage node).
 *
 * The web part needs the root helper from the server/ folder. The built-in
 * guide (menu NFS On Demand, tab Guide) explains the installation.
 *
 * @category Plugin
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
$fog_plugin = [];
$fog_plugin['name'] = 'nfsondemand';
$fog_plugin['description'] = 'NFS On Demand: keeps the NFS exports of your FOG storage '
    . 'closed and opens them only for the IP address of a computer that runs an '
    . 'imaging task (read-only for deploy, the capture folder read-write for '
    . 'capture), then closes them again. Works with this FOG server and with '
    . 'storage reached over SSH (Synology NAS, Linux, FOG storage nodes). '
    . 'Needs the root helper from the plugin\'s server folder: see the guide '
    . 'in the plugin menu.';
$fog_plugin['menuicon'] = 'fas fa-shield-halved fa-fw';
$fog_plugin['version'] = '1.0.0';
$fog_plugin['fog_min'] = '1.8.1';
$fog_plugin['author'] = 'vlapri';
