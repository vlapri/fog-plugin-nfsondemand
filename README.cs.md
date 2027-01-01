# NFS na vyžádání pro FOG

*[English](README.md)*

Plugin pro [FOG Project](https://fogproject.org) 1.8, který drží NFS exporty úložiště s image **zavřené** a otevírá je jen pro IP adresu počítače, který právě provádí úlohu, jen v rozsahu, který úloha potřebuje, a jen po dobu, kdy běží.

## Proč

Instalátor FOG sdílí složku s image přes NFS všem (`/images *(ro,...)` a `/images/dev *(rw,...)`) a úložiště NAS bývají nastavená stejně. Kdokoli v síti si pak sdílení připojí, zkopíruje všechny image (licencovaný software, uložená hesla, klíče k Wi-Fi, tajemství domény) a může zapisovat do složky pro capture.

S pluginem:

| Úloha | Přístup, jen pro počítač, který úlohu provádí |
|---|---|
| Deploy, Multicast, Test výkonu | složka s image, jen čtení |
| Capture | složka pro capture (`<složka s image>/dev`), čtení i zápis |
| mimo úlohy | nic: „access denied“ |

## Vlastnosti

- Funguje s exporty **tohoto FOG serveru** i úložišť přes **SSH**: Synology NAS, další úložné uzly FOG, libovolný linuxový NFS server.
- Vše se nastavuje ve webu FOG: cíle, který úložný uzel používá který cíl, režimy, nastavení.
- **Přehled** toho, co je právě otevřené: počítač, úloha, image, přístup. Pravidlo jde zavřít jedním tlačítkem.
- Režimy pro každý cíl: **Automaticky**, **Zavřeno** (neotevře se nic, ani pro úlohy) a **Otevřeno ručně** na omezenou dobu.
- Upozorní na trvalé exporty otevřené všem a na tomto serveru je umí vypnout (se zálohou), i když je aktualizace FOG zapíše znovu.
- **Log událostí** ve webu: co se otevřelo, zavřelo, co bylo odmítnuto a proč.
- Vestavěný **návod** v angličtině a češtině. Ovládání je ve výchozím stavu anglicky, češtinu jde zapnout v nastavení. Další jazyk je jeden soubor.
- Bezpečnost od základu: webový server exporty sám měnit nemůže. Pomocný skript běžící jako root ověří každý požadavek v databázi FOG (úloha běží, nastartovala z této adresy) a proti mezím, které může měnit jen root (cesty, sítě, volby exportu).

## Instalace

Stáhněte nejnovější `nfsondemand-<verze>.tar.gz` ze stránky [Releases](https://github.com/vlapri/fog-plugin-nfsondemand/releases). Stručně (návod v pluginu popisuje každý krok, i pro Synology):

```
tar xzf nfsondemand-*.tar.gz
sudo bash nfsondemand/server/install.sh
```

Pak ve FOG: **Plugin Management** > aktivovat a nainstalovat **nfsondemand**, otevřít **NFS na vyžádání**, přidat cíl, vybrat ho u úložných uzlů, vyzkoušet s jedním počítačem a zavřít trvalé exporty.

Návod: [English](nfsondemand/guide/guide.en.md) · [Česky](nfsondemand/guide/guide.cs.md)

## Požadavky

- FOG 1.8.1 nebo novější, na Linuxu se systemd.
- PHP pro příkazovou řádku s `pdo_mysql` a `posix`, `sudo`.
- Pro cíle přes SSH: uživatel na úložišti, který smí přes sudo spouštět jen `exportfs`.

## Jak to funguje

FOS se těsně před připojením sdílení s image zeptá FOG na svou úlohu (`service/hostinfo.php`). Plugin se do této odpovědi zapojí (`HOST_INFO_EXPOSE`) a přes pravidlo sudo, které nic jiného nepovoluje, požádá pomocný skript, aby na cíli spustil `exportfs -o ... <ip-klienta>:<cesta>`. Časovač systemd pravidlo zavře zhruba minutu po konci úlohy a vrací pravidla, která zmizela po restartu úložiště. Viz [docs/design.md](docs/design.md).

## Omezení

NFS věří IP adresám. Během úlohy by si export mohl připojit i počítač ve stejné síti, který převezme adresu počítače s úlohou. Počítač při deployi může číst všechny image ve složce s image. Sítě pro klonování oddělte od nedůvěryhodných a NFS na firewallu povolte jen z nich.

## Testy

```
php nfsondemand/server/tests/run-tests.php
```

## Licence

GPL-3.0-or-later, stejně jako FOG. Autor: vlapri. Plugin není součástí projektu FOG.
