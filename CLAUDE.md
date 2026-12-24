# aquatechservice.nl

## Extern zoeken en research: Firecrawl
- Gebruik standaard de Firecrawl-connector voor externe data en research: zoeken op het web, pagina's lezen, gestructureerde data (Alexandria), developer-docs, papers en wetgeving. Dus niet WebSearch, WebFetch of de `web-fetch`-agent.
- Zijn de Firecrawl-tools deferred, laad ze eerst met ToolSearch (zoekterm `firecrawl`). Geef subagents die extern zoeken dezelfde instructie mee.
- Alleen terugvallen op andere webtools als Firecrawl ontbreekt, faalt of niet geschikt is (pagina achter een login, lokale pagina). Meld dat in één regel.
- Zet nooit klantnamen, persoonsgegevens, interne hostnamen of secrets in zoekopdrachten of in `objective`.
