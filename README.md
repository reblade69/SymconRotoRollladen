# SymconRotoRollladen

> [!CAUTION]
> **Vor der Installation unbedingt ein Backup des Symcon-Systems erstellen!**

**Deutsch** | [English](README.en.md)

IP-Symcon-Modul für **Roto-Funkrollläden** an einem **Mediola-Gateway**: hoch, runter, stopp und Zwischenstellungen in Prozent. Die Befehle gehen direkt im Heimnetz an das Gateway, **ohne Cloud**.

---

## Inhalt

1. [Voraussetzungen](#voraussetzungen)
2. [Installation in Symcon](#installation-in-symcon)
3. [Einrichtung](#einrichtung)
4. [Variablen](#variablen)
5. [Gut zu wissen](#gut-zu-wissen)
6. [PHP-Befehle](#php-befehle)
7. [Fehlersuche](#fehlersuche)
8. [Technik](#technik)
9. [Änderungen](#änderungen)
10. [Entstehung](#entstehung)
11. [Haftungsausschluss](#haftungsausschluss)

---

## Voraussetzungen

- IP-Symcon ab 6.0
- Mediola-Gateway im Heimnetz, das Befehle unter `http://<Adresse>/cmd` annimmt. Entwickelt an einem AIO GATEWAY V6 E mit Firmware 1.26.4
- Die Rollläden sind bereits am Gateway angelernt (z. B. mit AIO CREATOR NEO) und stehen dort mit dem Typ `BK`

Gateways, die für Befehle ein Passwort oder einen Schlüssel verlangen, werden nicht unterstützt.

Tipp: dem Gateway im Router eine feste IP-Adresse geben. Die Adresse zeigt das Mediola-Programm ConfigTool NEO an.

## Installation in Symcon

> **Wichtig:** Vor der Installation ein Backup des Symcon-Systems anlegen.

1. Konsole öffnen → **Kern Instanzen → Modules → Hinzufügen**
2. Adresse eintragen: `https://github.com/reblade69/SymconRotoRollladen`

Update: in **Modules** beim Eintrag auf „Aktualisieren“ klicken.

## Einrichtung

Für jeden Rollladen eine eigene Instanz anlegen:

1. **Objekt hinzufügen → Instanz → „Roto Rollladen (Mediola)“**
2. Adresse des Gateways eintragen und übernehmen.
3. **Rollläden am Gateway suchen** klicken. Es erscheint eine Liste der Rollladen-IDs.
4. Eine ID eintragen und übernehmen.
5. Mit **Hoch**, **Stopp** und **Runter** prüfen, welcher Rollladen es ist und ob die Richtung stimmt.
6. Fahrzeiten mit der Uhr messen und eintragen.

| Feld | Bedeutung |
|---|---|
| Adresse des Mediola-Gateways | IP-Adresse oder Name, ohne `http://` |
| Rollladen-ID | 8 Zeichen, z. B. `01123456` |
| Fahrzeit ganz hoch | Sekunden von ganz unten bis ganz oben, Standard 20 |
| Fahrzeit ganz runter | Sekunden von ganz oben bis ganz unten, Standard 15 |
| Hoch und runter vertauschen | einschalten, wenn der Rollladen in die falsche Richtung fährt |

## Variablen

| Variable | Bedeutung |
|---|---|
| Fahren | Öffnen, Stop, Schließen |
| Position | 0 % = offen, 100 % = zu. Stellbar in Prozent |

## Gut zu wissen

- **Die Position ist gerechnet, nicht gemessen.** Die Rollläden melden nichts zurück. Wer mit der Handfernbedienung fährt, ändert die Anzeige in Symcon nicht.
- **Zwischenstellungen fahren immer zuerst ganz hoch**, dann die anteilige Zeit nach unten. So stimmt die Stellung auch dann, wenn die Anzeige vorher falsch war.
- Während der Fahrt zeigt „Position“ schon das Ziel. Nach „Stop“ steht dort die aus der Fahrzeit geschätzte Stellung.
- 50 % heißt halbe Fahrzeit. Das muss nicht genau die halbe Fensterhöhe sein.
- Mehrere Rollläden zusammen fahren: ein Skript wie unten verwenden. Das Modul sendet die Befehle nacheinander.
- Wird Symcon während einer Zwischenfahrt neu gestartet, fehlt der nächste Befehl. Der Rollladen fährt dann bis zum Anschlag.

## PHP-Befehle

```php
RequestAction($PositionID, 70);        // auf 70 % zu fahren
RequestAction($FahrenID, 0);           // 0 = Öffnen, 2 = Stop, 4 = Schließen
echo ROTO_Search(int $InstanzID);      // Rollladen-IDs am Gateway auflisten
```

Beispiel, zwei Rollläden zusammen auf 50 %:

```php
foreach ([$PositionLinksID, $PositionRechtsID] as $id) {
    RequestAction($id, 50);
}
```

## Fehlersuche

- **Suche findet nichts:** Öffnet `http://<Adresse>/cmd?XC_FNC=getstates` im Browser eine Liste mit `"type":"BK"`?
- **„Das Mediola-Gateway hat den Befehl nicht angenommen“:** Die Ursache steht in den Meldungen und im Debug-Fenster der Instanz.
- **Befehl ohne Fehler, Rollladen fährt nicht:** Das Gateway bestätigt nur den Empfang des Befehls, nicht die Fahrt. ID und Funkreichweite prüfen.
- **Zwischenstellung passt nicht:** Fahrzeiten neu messen. „Fahrzeit ganz hoch“ lieber etwas zu lang als zu kurz.

## Technik

`RotoRollladen` → HTTP → Mediola-Gateway → Funk → Rollladen

Befehl: `/cmd?XC_FNC=SendSC&type=BK&data=01<ID><Befehl>` mit `01` = hoch, `00` = runter, `02` = stopp

Selbsttest ohne Symcon: `php tests/run.php`

## Änderungen

| Version | Änderung |
|---|---|
| 1.0 | Erste Version |

## Entstehung

Dieses Modul wurde von Reblade gemeinsam mit **Claude** (KI-Assistent von Anthropic) entwickelt.
Konzept, Tests auf dem eigenen System und Freigabe liegen bei Reblade; große Teile des Codes und der
Dokumentation hat Claude geschrieben.

## Haftungsausschluss

Die Nutzung dieses Moduls erfolgt **auf eigene Gefahr**. Die Software wird „wie besehen“ (*as is*)
bereitgestellt, **ohne jede Gewährleistung oder Garantie**, weder ausdrücklich noch stillschweigend,
insbesondere nicht für Funktionsfähigkeit, Fehlerfreiheit oder Eignung für einen bestimmten Zweck.

Soweit gesetzlich zulässig, übernehmen die Autoren **keine Haftung** für Schäden jeglicher Art, die
aus der Nutzung oder Nichtnutzung des Moduls entstehen – etwa Abstürze, Fehlfunktionen oder
Datenverlust in IP-Symcon, Störungen oder Schäden an Rollläden, Fenstern oder am Gateway. Befehle an die
Rollläden werden ohne weitere Sicherheitsabfrage gesendet; das Modul erkennt weder Hindernisse noch offene
Fenster. Bitte vor der Installation ein Backup der Symcon-Installation anlegen.

Dies ist kein offizielles Produkt der Roto Frank Gruppe, der mediola – connected living AG, der Symcon GmbH
oder von Anthropic. Alle genannten Marken gehören ihren jeweiligen Inhabern.
