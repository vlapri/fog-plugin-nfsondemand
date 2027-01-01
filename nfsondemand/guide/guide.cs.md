# NFS na vyžádání pro FOG

## Co plugin dělá

FOG posílá image do počítačů přes NFS. Instalátor FOG sdílí složku s image **všem**: kterýkoli počítač v síti si může připojit `/images`, zkopírovat všechny image (s licencovaným softwarem, uloženými hesly, klíči k Wi-Fi, tajemstvími domény) a zapisovat do `/images/dev`. Úložiště NAS bývá nastavené stejně.

Plugin drží NFS exporty zavřené. Když počítač spustí úlohu, plugin otevře export **jen pro IP adresu tohoto počítače** a jen v rozsahu, který úloha potřebuje:

| Úloha | Přístup |
|---|---|
| Deploy, Multicast, Deploy – ladění, Test výkonu | složka s image, jen čtení |
| Capture, Capture – ladění | složka pro capture (`<složka s image>/dev`), čtení i zápis |
| Obnova souborů (photorec) | složka pro capture, čtení i zápis |

Zhruba minutu po konci úlohy se pravidlo zase zavře. Ostatní počítače dostanou „access denied“, s úlohou i bez ní.

Funguje s NFS exporty **tohoto FOG serveru** i úložišť, ke kterým se připojuje přes **SSH**: Synology NAS, jiný úložný uzel FOG, libovolný linuxový NFS server.

## Jak to funguje

1. Počítač nastartuje úlohu. FOS (Linux, který úlohu provádí) se zeptá FOG na svou úlohu (`service/hostinfo.php`).
2. Těsně předtím, než FOG odpoví, požádá plugin přes sudo svůj **pomocný skript** `/usr/local/sbin/fog-nfsondemand`, aby otevřel NFS pro adresu, která se ptala.
3. Pomocný skript vše ověří znovu: úloha existuje a běží, počítač ji nastartoval z této adresy, adresa patří do sítí klientů cíle a vše zůstává v mezích ze souboru `/etc/fog-nfsondemand/limits.conf`. Pak na cíli spustí `exportfs -o ... <ip>:<cesta>`, místně nebo přes SSH.
4. FOS export připojí a provede úlohu.
5. Časovač spouští pomocný skript každých 30 sekund. Ten zavírá pravidla skončených úloh a vrací zpět pravidla, která zmizela po restartu úložiště.

Webový server sám exporty nikdy nemění. Jeho pravidlo sudo povoluje jen `fog-nfsondemand web ...` a pomocný skript odmítne vše mimo meze, které může změnit jen root.

## Požadavky

- FOG 1.8.1 nebo novější.
- Na FOG serveru: PHP pro příkazovou řádku s `pdo_mysql` a `posix`, `sudo`, `systemd`.
- Pro cíl na tomto serveru: NFS server (`nfs-kernel-server` nebo `nfs-utils`).
- Pro cíl přes SSH: uživatel na úložišti, který smí přes sudo spouštět **jen** `exportfs`, a SSH z FOG serveru na úložiště.
- Počítače musí k úložišti přicházet ze stejné adresy, ze které nastartovaly (bez NAT mezi nimi a FOG).

## Instalace

1. Stáhněte vydání a rozbalte ho na FOG serveru, například do `/root/fog-plugin-nfsondemand`.
2. Jako root nainstalujte serverovou část:

```
sudo bash /root/fog-plugin-nfsondemand/nfsondemand/server/install.sh
```

   Nainstaluje pomocný skript, pravidlo sudo pro webový server, časovač úklidu a rotaci logu, zapíše první `/etc/fog-nfsondemand/limits.conf` a zkopíruje webovou část do `/opt/fog/plugins/nfsondemand`. Opakované spuštění aktualizuje pomocný skript a ponechá vaše meze, klíče a logy.

3. Ve webu FOG otevřete **Plugin Management**, aktivujte **nfsondemand** a pak ho nainstalujte.
4. Otevřete **NFS na vyžádání > Cíle** a přidejte cíl (viz části níže).
5. Na stránce **Úložné uzly** vyberte u každého úložného uzlu FOG cíl, který ho obsluhuje.
6. Vyzkoušejte s jedním počítačem: spusťte Performance Test nebo deploy a sledujte stránky **Přehled** a **Události**.
7. Když vše funguje, zavřete trvalé exporty otevřené všem (viz níže). Do té doby plugin sice přidává pravidla, ale všichni mají přístup přes ta stará.

> Plugin jde nahrát i přes Plugin Management. Instalátor serverové části ale i tak spusťte ze staženého adresáře: plugin sám nic jako root nainstalovat neumí.

## Kontrola mezí

`/etc/fog-nfsondemand/limits.conf` je plot kolem všeho, co jde nastavit ve webu. Změnit ho může jen root a po změně není potřeba nic restartovat.

| Nastavení | Význam |
|---|---|
| `allowed_ro_path[]` | cesty, které se smí sdílet jen pro čtení (složky s image) |
| `allowed_rw_path[]` | cesty, které se smí sdílet se zápisem (složky pro capture) |
| `allowed_network[]` | sítě, jejichž adresy vůbec smí dostat pravidlo (výchozí jsou privátní sítě) |
| `allow_no_root_squash` | povolit volbu exportu `no_root_squash` (export na Synology ji většinou potřebuje) |
| `allow_manual_rw` | povolit ruční otevření se zápisem (výchozí je vypnuto) |
| `max_manual_minutes` | nejdelší ruční otevření |
| `max_rule_hours` | nejdelší život jakéhokoli pravidla |

Instalátor vyplní cesty podle úložných uzlů FOG: cestu uzlu jen pro čtení a `<cesta uzlu>/dev` se zápisem.

## Cíl: tento FOG server

1. **Cíle > Přidat cíl**, druh **Tento FOG server**. Plugin vyplní cesty a volby exportu, které používá samotný FOG, a sítě síťových karet tohoto serveru.
2. Zkontrolujte **sítě klientů**: přidejte sítě počítačů, které k FOG přicházejí přes router.
3. Na stránce **Úložné uzly** vyberte cíl u uzlu, jehož adresa je tento server (uzel má značku *tento server*).
4. Vyzkoušejte s jedním počítačem.
5. Vypněte vlastní exporty FOG. Instalátor FOG zapisuje `/etc/exports.d/fog.exports` s `/images` a `/images/dev` otevřenými všem. **Přehled** je ukazuje červeně s tlačítkem **Vypnout tyto exporty**: řádky zakomentuje a uloží zálohu souboru. V **Nastavení** můžete pomocnému skriptu povolit, aby to dělal sám, kdykoli se řádky vrátí.

> Každá aktualizace FOG zapíše `/etc/exports.d/fog.exports` znovu. Po aktualizaci se podívejte do Přehledu, nebo v Nastavení přepněte **Exporty otevřené všem** na **Na tomto serveru je vypnout samy**.

## Cíl: Synology NAS přes SSH

Na NAS (DSM 7):

1. **Ovládací panel > Uživatel a skupina**: vytvořte uživatele, například `fognfs`, s dlouhým náhodným heslem, ve skupině **administrators** (sudo v DSM smí používat jen správci). Odepřete mu všechny sdílené složky a aplikace, které nepotřebuje. Složku `homes` mu ale **neodpírejte**: sshd z ní musí číst jeho `authorized_keys`.
2. **Ovládací panel > Terminál a SNMP**: zapněte SSH. V **Zabezpečení > Brána firewall** povolte SSH jen z FOG serveru.
3. **Ovládací panel > Uživatel a skupina > Pokročilé**: zapněte službu domovských složek uživatelů.
4. Ve FOG: **Cíle > Přidat cíl**, druh **Synology NAS přes SSH**, server = adresa NAS. Na stránce cíle stiskněte **Ukázat klíč**: vytvoří klíč pomocného skriptu a ukáže řádek pro `authorized_keys`.
5. Přihlaste se na NAS jako správce a řádek uložte (domovská složka `fognfs` je `/var/services/homes/fognfs`):

```
sudo -i
H=/var/services/homes/fognfs
mkdir -p $H/.ssh
cat > $H/.ssh/authorized_keys     # vložte řádek, pak Ctrl+D
chown -R fognfs:users $H
chmod 700 $H $H/.ssh
chmod 600 $H/.ssh/authorized_keys
```

6. Povolte uživateli `fognfs` spouštět přes sudo jen `exportfs`. DSM nemá visudo, soubor proto pečlivě zkontrolujte:

```
which exportfs                      # DSM 7: /sbin/exportfs
echo 'fognfs ALL=(root) NOPASSWD: /sbin/exportfs' > /etc/sudoers.d/fognfs
chmod 440 /etc/sudoers.d/fognfs
sudo -l -U fognfs                   # musí ukázat /sbin/exportfs
```

   Cesta musí být stejná jako **exportfs na serveru** v nastavení cíle.

7. Ve FOG na stránce cíle: **Načíst klíč serveru**, porovnejte otisk s NAS (na NAS `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`), **Důvěřovat**. Pak **Vyzkoušet spojení**.
8. Na stránce **Úložné uzly** vyberte cíl u všech uzlů NAS. Jeden NAS s adresou v několika sítích je jeden cíl pro všechny své uzly.
9. Vyzkoušejte s jedním počítačem. Pak v DSM odeberte trvalé pravidlo: **Ovládací panel > Sdílená složka > images > Upravit > Oprávnění NFS**, smažte pravidlo pro `*` (nebo pro celé sítě).

> Velká aktualizace DSM může `/etc/sudoers.d/fognfs` smazat. Přehled pak ukáže cíl jako nedostupný („sudo on … does not let fognfs run /sbin/exportfs“): soubor vraťte.

DSM zapisuje každé přihlášení přes SSH do protokolu připojení. Cíl, na kterém nic není otevřené, se kontroluje každých 10 minut; **Nastavení > Kontrolovat nečinné cíle přes SSH** to zředí, nebo vypne (cíl se pak kontaktuje jen kvůli úlohám).

Volby exportu předvolby Synology (`async,no_wdelay,crossmnt,no_root_squash,insecure_locks,sec=sys`; pro capture `subtree_check` místo `crossmnt`, protože `dev` je složka uvnitř sdílené složky) odpovídají nastavení DSM *Squash: Bez mapování*. Porovnejte je s tím, co `exportfs -v` ukazoval u vašeho dřívějšího pravidla v DSM, a pokud bylo jiné, upravte je.

## Cíl: jiný linuxový server nebo úložný uzel FOG přes SSH

1. Vytvořte pro pomocný skript uživatele, například `fognfs`, bez hesla: `useradd -m -s /bin/sh fognfs`.
2. Povolte mu přes sudo jen exportfs, příkazem `visudo -f /etc/sudoers.d/fognfs`:

```
fognfs ALL=(root) NOPASSWD: /usr/sbin/exportfs
```

3. Ve FOG přidejte cíl (druh **Jiný úložný uzel FOG** nebo **Jiný linuxový NFS server**), stiskněte **Ukázat klíč** a řádek vložte do `/home/fognfs/.ssh/authorized_keys` (složka 700, soubor 600, vlastník `fognfs`).
4. **Načíst klíč serveru**, porovnat, **Důvěřovat**, **Vyzkoušet spojení**.
5. Zkontrolujte volby exportu: `anonuid` a `anongid` musí odpovídat vlastníkovi složky s image na tom serveru.
6. Vyberte cíl na stránce **Úložné uzly**, vyzkoušejte a pak na tom serveru odeberte trvalé exporty otevřené všem z `/etc/exports` nebo `/etc/exports.d` a spusťte `exportfs -ra`.

## Úložné uzly

Každý úložný uzel FOG používá jeden cíl, nebo žádný. Uzel bez cíle není spravovaný: plugin pro jeho úlohy nic neotevře, takže fungují jen tehdy, když jsou exporty uzlu otevřené jinak.

Cesta uzlu ve FOG musí být složka s image cíle. Když se liší, stránka upozorní.

## Režimy

Každý cíl má režim, který se nastavuje v Přehledu:

- **Automaticky**: NFS se otevře pro každou úlohu a po ní se zavře. Běžný režim.
- **Zavřít**: neotevře se nic, ani pro úlohy. Co je otevřené, zavře se hned. Pro údržbu, nebo když něco vypadá špatně. Úlohy, které cíl používají, se nepřipojí, dokud ho nepřepnete zpět.
- **Otevřít ručně**: jedna adresa nebo síť dostane na omezenou dobu přístup jen pro čtení (se zápisem jen při `allow_manual_rw = yes`). Úlohy fungují dál. Když čas vyprší, cíl se sám vrátí do režimu Automaticky.

Přehled také vypisuje všechna otevřená pravidla s počítačem, úlohou a image. **Zavřít** jedno pravidlo hned ukončí.

## Bezpečnost

Co plugin chrání:

- Mimo úlohy si image nikdo nepřipojí.
- Během úlohy má přístup jen počítač, který ji provádí, a jen k tomu, co úloha potřebuje: deploy čte, capture zapisuje jen do složky pro capture.
- Účet webového serveru nemůže plugin zneužít ke sdílení čehokoli jiného: smí jen požádat pomocný skript a ten povolí jen cesty, sítě a volby z `limits.conf`.
- Pomocný skript se k cílům přes SSH připojuje vlastním klíčem. Klíč funguje jen z FOG serveru (`from=`) a uživatel na cíli smí spouštět jen exportfs.

Co plugin neumí:

- NFS věří IP adresám. Během úlohy by si export mohl připojit i jiný počítač ve stejné síti, který převezme adresu počítače s úlohou. Kde to jde, oddělte sítě pro klonování od nedůvěryhodných.
- Počítač při deployi může číst všechny image ve složce s image, nejen svůj: NFS export je celá složka.
- Nenahrazuje firewall. NFS na úložiště povolte jen ze sítí vašich počítačů.

## Kontrola a řešení potíží

- `sudo fog-nfsondemand doctor` zkontroluje instalaci a všechny cíle.
- Stránka **Události** ukazuje, co plugin udělal a proč něco odmítl. Soubor je `/var/log/fog-nfsondemand/events.log`.
- Chyby hooku jsou i v logu chyb FOG (FOG > Log Viewer, *faults*).

| Potíž | Co dělat |
|---|---|
| FOS skončí s „mount: ... access denied by server“ | Podívejte se do Událostí: bylo pravidlo otevřeno, odmítnuto, nebo selhalo? Má uzel přiřazený cíl? |
| Odmítnuto: adresa je mimo sítě klientů | Přidejte síť počítače do sítí klientů cíle. |
| Odmítnuto: úloha nastartovala z jiné adresy | Počítač mezi startem a FOS změnil adresu (DHCP). Dejte mu pevnou rezervaci, nebo vypněte **Adresa při startu**. |
| Selhalo: sudo: a password is required | Na cíli chybí pravidlo sudo nebo má jinou cestu k exportfs. |
| Selhalo: Host key verification failed | Klíč serveru cíle se změnil: načtěte ho znovu, porovnejte, potvrďte. |
| Odmítnuto: cesta není povolená v limits.conf | Jako root přidejte cestu do `limits.conf`, nebo opravte cíl. |
| Přehled hlásí, že poslední kontrola byla dávno | `systemctl status fog-nfsondemand-cleanup.timer` |

## Po aktualizaci FOG

- FOG znovu zapíše `/etc/exports.d/fog.exports`: exporty znovu vypněte (Přehled je ukáže), nebo to nechte na pomocném skriptu (Nastavení).
- Plugin je v `/opt/fog/plugins/nfsondemand`, mimo webovou složku, takže ho aktualizace ponechá. V Plugin Management zkontrolujte, že je pořád aktivní a nainstalovaný.

## Odinstalace

1. Jako root: `sudo bash /opt/fog/plugins/nfsondemand/server/uninstall.sh --restore-exports` (nebo `--keep-exports-off`). Nejdřív zavře všechna pravidla. S `--restore-exports` vrátí exporty tohoto serveru, které vypnul, takže FOG může nasazovat jako dřív. `--purge` smaže i meze, klíče a logy.
2. Pokud chcete původní chování, vraťte trvalá pravidla NFS na cílech přes SSH.
3. Ve FOG: Plugin Management, plugin odeberte.

## Soubory

| Cesta | Co to je |
|---|---|
| `/usr/local/sbin/fog-nfsondemand` | pomocný skript (běží jako root) |
| `/etc/fog-nfsondemand/limits.conf` | meze (jen root) |
| `/etc/fog-nfsondemand/keys/` | klíče SSH k cílům (jen root) |
| `/etc/fog-nfsondemand/known_hosts/` | potvrzené klíče serverů cílů |
| `/etc/sudoers.d/fog-nfsondemand` | webový server smí volat pomocný skript |
| `/var/lib/fog-nfsondemand/state.json` | otevřená pravidla a poslední kontrola každého cíle |
| `/var/log/fog-nfsondemand/events.log` | log událostí |
| `fog-nfsondemand-cleanup.timer` | úklid každých 30 sekund |
