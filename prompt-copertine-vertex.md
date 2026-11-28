Lavori su young.it per Germano Milite. Leggi CLAUDE.md e le skill del repository fufflix/young, ramo claude/young-archivio-immagini-d0850y. Uso solo Windows, mai Apple. Rispondi in italiano, breve.

OBIETTIVO
Generare con Vertex AI (Nano Banana Pro) le copertine per gli articoli più importanti dell'archivio di young.it (https://young.it/archivio/, WordPress separato) e impostarle come immagine in evidenza. Tutto da questa sessione e da questo ambiente.

REGOLE ASSOLUTE (l'utente le ha chieste esplicitamente)
- Solo Vertex AI. Mai Higgsfield, mai Kie.ai, mai foto di Wikimedia Commons o di altri archivi.
- Mai avviare, riattivare o mandare compiti ad altre sessioni o ambienti.
- Niente passaggi a carico dell'utente: niente screenshot, niente controlli, niente console da aprire. Se una cosa non è possibile, dillo in una riga.
- Non affermare nulla che non hai verificato. Se uno strumento non ti mostra un dato, di' "non lo vedo", non "non c'è".
- Preventivo prima di spendere: nessuna generazione oltre la prova senza ok esplicito.
- Quando l'utente scrive "fermo" ti fermi subito.

STATO DELL'AMBIENTE "Young.it"
- Variabili: GOOGLE_CLOUD_PROJECT=partner-512920, VERTEX_LOCATION=global.
- Segreto di rete di tipo "GCP access token (with Service Account Key)" per gli host aiplatform.googleapis.com e us-central1-aiplatform.googleapis.com: il proxy inserisce da solo il token. Nelle chiamate usa l'header "Authorization: Bearer dummy" (il proxy lo sostituisce).
- Altri segreti già presenti: young.it (API dell'archivio e MCP del sito) e api.cloudflare.com.

API DELL'ARCHIVIO (amministratore)
- Plugin: curl -sS -X POST "https://young.it/archivio/?rest_route=/young-archivio/v1/run" -H "Content-Type: application/json" -H "Authorization: Bearer dummy" -d '{"tool":"sql","args":{"query":"SELECT ..."}}'. Strumenti: info, cerca, sostituisci, annulla, registro, leggi_opzione, scrivi_opzione, sql (solo SELECT), svuota_cache, prova_regole, tema_usa. Prefisso tabelle arx_.
- REST WordPress: https://young.it/archivio/?rest_route=/wp/v2/... con lo stesso header.

PASSI
1. Prova di accesso a Vertex: una chiamata countTokens su https://aiplatform.googleapis.com/v1/projects/partner-512920/locations/global/publishers/google/models/gemini-2.5-flash:countTokens . Se risponde 401/403 riporta l'errore esatto e fermati.
2. Una sola immagine di prova con Nano Banana Pro su Vertex (modello gemini-3-pro-image-preview o il nome attuale di Nano Banana Pro; verifica il nome corretto prima), 16:9, per l'articolo ID 71374 "Multi level Marketing: come non farsi truffare e come farsi risarcire". Stile approvato dall'utente (vedi prove-copertine/anteprima1.jpg ... anteprima5.jpg): illustrazione editoriale a collage di carta, colori caldi crema e antracite con accenti arancioni, soggetto nel quadrato centrale, angolo in alto a destra libero, nessun testo, nessun logo, nessuna persona reale. Prompt di esempio: "Editorial illustration in layered paper-cut collage style: a tall pyramid built from many small faceless paper figures, the few at the top holding gold coins while the ones at the base hold empty pockets, a cracked base. Muted warm palette, charcoal and cream with orange accents, textured paper, soft shadows. Main subject centered inside the central square of the frame, plain textured background continuing to the left and right edges, top-right corner empty. No text, no letters, no logos, no real people."
3. Mostra l'immagine all'utente (SendUserFile) e riporta: modello, dimensioni, peso, costo per immagine dal listino ufficiale Google Vertex AI (cita la pagina; se non verificabile scrivi "da verificare") e totale per 100 e 200 immagini. Fermati e aspetta l'ok.
4. Con l'ok: scegli gli articoli da wordpress/young-archivio/candidati-copertine.csv (150 articoli di Germano Milite, i più lunghi; scarta quelli dove un'illustrazione non ha senso) e genera le copertine. Prima 3 articoli completi da mostrare all'utente, poi il resto.

PUBBLICAZIONE DI OGNI COPERTINA
- JPEG 16:9, lato lungo almeno 1200 px (meglio 1600), peso massimo 400 kB, nessun ingrandimento.
- Subito prima: rileggi l'articolo (GET /wp/v2/posts/ID?context=edit) e controlla che featured_media sia 0. Non sostituire mai un'immagine già presente.
- Carica: POST /wp/v2/media con il file; poi POST /wp/v2/media/MEDIA_ID con alt_text descrittivo, caption "Immagine generata con AI" e post=ID.
- Imposta: POST /wp/v2/posts/ID con {"featured_media":MEDIA_ID}, poi ripeti la stessa chiamata una seconda volta (serve perché Yoast aggiorni l'immagine social dalla prima immagine del testo alla copertina).
- Svuota la cache (tool svuota_cache) e verifica da visitatore: pagina 200, og:image uguale alla copertina e raggiungibile.
- Salva l'elenco ID articolo / ID media in un file sul ramo, per poter annullare.

CONTESTO GIÀ FATTO (non rifarlo)
Archivio sistemato: 301 dai vecchi sottodomini blog/news/culture.you-ng.it, sezioni Blog/News/Culture, veri 404 (snippet Code Snippets ID 5), immagini rotte tolte con regole di output, copertina predefinita "Archivio YOUng" come og:image di ripiego, 101 titoli scritti, doppioni con 301. Registri e backup sul ramo claude/young-archivio-immagini-d0850y.
