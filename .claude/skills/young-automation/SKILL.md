---
name: young-automation
description: Scrivere, correggere, ottimizzare e pubblicare articoli su young.it (bozze, immagini, SEO) tramite il server MCP Young. Usare per ogni lavoro sul sito.
---

> **Utente: solo Windows.** Mai Mac né altro di Apple: niente domande sul sistema, niente istruzioni o scorciatoie per Mac, macOS, iPad, iPhone o Safari.

# Young Automation

## Accesso
MCP Young: `https://young.it/wp-json/young-mcp/v1/mcp` (JSON-RPC, `tools/call`). Se non è tra i tool, chiamalo con curl: header `Authorization: Bearer dummy` (il proxy inserisce il token vero), `Content-Type: application/json`, `Accept: application/json, text/event-stream`. Primo: `site_info`. Lettura `get_post` (HTML grezzo), modifica `update_post`, immagini `upload_image`/`update_media`.

## Regole fisse
1. Scrivere o correggere un testo: prima leggi `stile.md`.
2. Bozza (`create_post`, `draft`) → link di anteprima all'autore. Pubblica o modifica pezzi online SOLO dopo un ok esplicito in chat.
3. Prima di modificare un pezzo esistente salva l'HTML originale; sostituzioni mirate, mai rigenerare il contenuto.
3b. Controlla SEMPRE il sito: subito prima di ogni segnalazione, proposta o modifica su un pezzo rileggi `get_post` (e la pagina pubblica se è online) e confronta `modified`. Mai lavorare o riferire su una copia letta in precedenza: l'autore aggiorna mentre lavori.
4. Nessun fatto, cifra o citazione inventata: il non verificato si segna [DA VERIFICARE] e non si pubblica. Ogni dato con fonte attribuita nel testo; link solo se necessari (regole in `stile.md`).
5. Dopo la pubblicazione verifica online `<title>`, meta description, og:image.
6. La dicitura AI la aggiunge il plugin Young SEO: non scriverla. Categorie solo esistenti (`list_terms`).

## SEO
Keyword, titolo SEO ≤60 caratteri, meta description 120-160, riassunto, alt di ogni immagine, `seo_audit` prima della consegna. Titoli: l'autore scrive SEMPRE per provocare, con toni accesi e molto aggressivi, e per far reagire i bersagli (prende circa una querela al mese e va bene così). Titoli provocatori, taglienti, ironici, nella voce dei suoi pezzi recenti su young.it: guardali prima di scrivere e scrivi almeno 10 varianti, scegli la più forte, mai la prima. La cautela legale NON è un criterio per i titoli (decisione dell'autore). Restano obbligatori solo fatti veri e verificati, mai inventati: la provocazione si appoggia a un dato reale.

## Immagini
- Preferire immagini vere; mai sostituire quelle già pubblicate senza richiesta. Mai immagini realistiche generate di persone reali (per loro foto con diritti o screenshot dei canali pubblici).
- Generatore: fino al 15/01/2027 Vertex AI (Nano Banana) → Kie.ai → Higgsfield; dopo, Higgsfield → Kie.ai.
- Sorgente ≥1600 px sul lato lungo, niente upscaling; file finale ≤400 kB (JPEG 80-88 o lato 1600 px) controllando la nitidezza.
- **Due immagini, sempre. Copertina (in evidenza) SEMPRE 16:9, ≥1200 px. Immagine di anteprima social (`seo.og_image`) SEMPRE 1:1 (quadrata).** Decisione dell'autore, non si discute e non si chiede: il 1:1 serve per le anteprime corrette sui social. Se l'autore allega un'immagine quadrata, è l'anteprima social 1:1: usala così com'è (anche 1080×1080) come `og_image`, e costruisci la copertina 16:9 dalla stessa grafica senza ritagliare testi e volti (estendi lo sfondo se serve). Mai impostare il quadrato come copertina né il 16:9 come og:image.
- Caricamento: `upload_image` (`data_base64` per i file allegati o generati), alt e didascalia ("Immagine generata con AI" se generata). La copertina 16:9 con `set_featured`; la 1:1 collegata al post (non in evidenza) e impostata in `seo.og_image`. File ≤400 kB.
- Grafica 1:1: testi, loghi e volti con margine dai bordi, angolo in alto a destra libero (icona "i"). Massimo 3 righe e ~8 parole, lettere maiuscole grandi e leggibili da mobile.
- Dopo una modifica all'og:image, l'autore fa "Riesegui lo scraping" nel Sharing Debugger di Facebook.
- Versione post foto 4:5 (1080×1350, ≤400 kB) per articoli e long form: stessa grafica con testo più grande, margine ≥70 px sui lati e "young.it" in basso (nel post foto non c'è la riga col dominio; il link va nel testo o nel primo commento). Caricala collegata al post, non in evidenza.
