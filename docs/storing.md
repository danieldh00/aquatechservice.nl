# De site ligt eruit of doet raar

Voor wie live (aquatechservice.nl) moet herstellen, ook als Daniël er niet is. Nodig: root op de Proxmox-host. Alle commando's hieronder
gaan daar. Voor de testsite is het `aquatechservice-site` in plaats van `aquatechservice-live`. Hoe alles werkt staat in `vps/README.md`.

## Eerst kijken
1. `https://aquatechservice.nl/health` zegt wat er mis is: `database`, `pagina-opbouw`, `achtergrondtaken`, `back-up`, `mail` of `schijf`.
2. `aquatechservice-live status` toont de versie, de containers, de laatste back-up en de kopieën buiten de VPS.

| Wat je ziet | Wat je doet |
| --- | --- |
| Een foutpagina van Cloudflare met 1033, of in `status` staat geen `tunnel` | De tunnel is weg: `aquatechservice-live --token`, en plak het token uit Cloudflare (Networking > Tunnels > `aquatechservice-live`) |
| 502, 503 of een lege pagina | Wacht 15 minuten: een container die hangt start vanzelf opnieuw. Daarna: `aquatechservice-live bijwerken` |
| `status` krijgt geen verbinding | De VPS zelf ligt eruit. Kijk bij de provider en start hem opnieuw; de site start vanzelf |
| "uitgesteld" of "te weinig schijfruimte" | De schijf of het geheugen van de VPS is vol. De site draait door. Maak ruimte; de shop en de Hub staan op dezelfde schijf |
| Niemand kan inloggen | `aquatechservice-live gebruiker <e-mail>` geeft een nieuw wachtwoord en haalt de code van de telefoon eraf |
| Een nieuwe versie heeft een fout | De database blijft zoals hij is. Draai de wijziging terug met een pull request naar `develop` en een release (`docs/pull-requests.md`), daarna `aquatechservice-live bijwerken` |
| Inhoud is kwijt of kapot | Zet een back-up terug, zie hieronder |

## Een back-up terugzetten
1. `aquatechservice-live terugzetten x` geeft een fout met de namen van alle back-ups. De naam is datum en tijd in UTC.
2. `aquatechservice-live terugzetten <naam>`. Eerst wordt vanzelf een back-up gemaakt van wat er nu staat.
3. Aanvragen van na die back-up zijn weg uit het beheer; de mails ervan zijn er nog. Wat na die back-up is verwijderd staat er weer:
   verwijder het opnieuw, zeker als een klant daarom heeft gevraagd.

## De VPS is helemaal weg
De Proxmox-host heeft van elke nacht een kopie, met de sleutel die erbij hoort.
1. Neem een nieuwe VPS met Docker, git en rsync, en een gebruiker met sudo zonder wachtwoord. Log er één keer op in vanaf de host met ssh.
2. `LIVE_SSH=<gebruiker>@<nieuwe VPS> aquatechservice-live --token`: installeert de site en vraagt het token van de tunnel. DNS hoeft niet anders.
   Zet eerst de oude VPS uit als die nog half werkt, anders krijgt die een deel van de bezoekers.
3. `aquatechservice-live kopie-terugzetten x` geeft de namen van de kopieën; daarna `aquatechservice-live kopie-terugzetten <naam>`.
4. `aquatechservice-live kopie-instellen`, zodat ook de nieuwe VPS elke nacht wordt gekopieerd.
5. Controleer inloggen, een foto in een aanvraag, en stuur een testmail bij Instellingen > Microsoft 365.

Is de Proxmox-host ook weg, dan zijn de kopieën weg. De code en de inhoud van 29 december 2026 staan in deze repository.
