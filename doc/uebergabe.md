# Übergabe, Stand 17.12.2026

Branch `development`, alles gepusht. Tests zuletzt grün (166). Die Depot-Insights (Phasen 1 bis 6) sind fertig,
Details zur Technik stehen in `CLAUDE.md`.

## Zuhause einrichten

Git bringt nur den Code mit. Die zusammengeführte Datenbank `moneymate` mit den nachgetragenen Buchungen,
Käufen, Verkäufen und Kursen liegt nur auf dem Rechner, auf dem zuletzt gearbeitet wurde.

1. Dort einen Dump ziehen und mitnehmen (enthält Finanzdaten, nicht ins Repo legen):
   `mysqldump -u <user> -p --single-transaction moneymate > moneymate.sql`
2. Zuhause die alte Datenbank sichern, dann den Dump in eine neue Datenbank einspielen und `DATABASE_URL` darauf zeigen lassen.
3. `APP_DB_ENCRYPTION_KEY` muss derselbe sein wie auf dem anderen Rechner. Sonst lassen sich die Bankzugänge
   und das Börsenverlag-Passwort nicht entschlüsseln.
4. `git pull`, `make install`, `bin/console doctrine:migrations:migrate`, `bin/console cache:clear --no-debug`, `make run`
5. Optional `public/uploads/bank-logos` kopieren (nicht im Git).

## Zuletzt gemacht

- Vergleichs-ETF (MSCI World) läuft über `EUNL.DE` in Euro statt in Dollar
- Depotseite: vier Kacheln, Dividenden pro Jahr, Rendite auf den Einstand, Anteil der Ausgaben, den die Dividenden decken
- Kategorien: Schalter „Saving“ für Geld, das zurückgelegt wird
- Neue Seite „Goal & planning“ (`/depot/plan`), neues Feld TER im Dialog der Position

## Noch einzutragen

- [ ] Kategorien: „Saving“ bei „Altersvorsorge“ einschalten, Überweisungen ohne Kategorie zuordnen
- [ ] Goal & planning: monatliche Lücke und Sparrate (nur was wirklich neu eingezahlt wird)
- [ ] TER der drei ETFs, Land und Sektor von Cloudflare (Positionsseite, „Edit“)

## Offen, nichts davon ist begonnen

- Cron für `app:prices:update` einrichten (Zeile steht in `CLAUDE.md`)
- `composer audit` meldete 122 Sicherheitshinweise, Pakete aktualisieren
- Rendite p.a. erst nach längerer Haltedauer als 90 Tagen zeigen (kurze Positionen ergeben extreme Werte)
- Abruf des Verrechnungskontos ist fest auf 90 Tage eingestellt
- TTWROR (braucht Stückzahlen pro Tag)

Mobilansicht ist bewusst kein Thema: Die App läuft nur am Desktop.
