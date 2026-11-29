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
Keyword, titolo SEO ≤60 caratteri, meta description 120-160, riassunto, alt di ogni immagine, `seo_audit` prima della consegna. Titoli e descrizioni sempre difendibili sul piano legale.

## Immagini
- Preferire immagini vere; mai sostituire quelle già pubblicate senza richiesta. Mai immagini realistiche generate di persone reali (per loro foto con diritti o screenshot dei canali pubblici).
- Generatore: fino al 15/01/2027 Vertex AI (Nano Banana) → Kie.ai → Higgsfield; dopo, Higgsfield → Kie.ai.
- Sorgente ≥1600 px sul lato lungo, niente upscaling; file finale ≤400 kB (JPEG 80-88 o lato 1600 px) controllando la nitidezza.
- Copertina 16:9, ≥1200 px; `upload_image` (`data_base64` per i file generati), alt e didascalia ("Immagine generata con AI" se generata), `set_featured`.
- Anteprima social mobile first (articoli e long form): Facebook su mobile mostra solo il quadrato centrale alto quanto l'immagine (verificato il 20/11/2026), su desktop quasi tutta. Copertina 1600×900 = og:image: testi, loghi e volti solo nel quadrato centrale con margine (x 440-1160, y 60-840), angolo in alto a destra libero (icona "i"); ai lati solo sfondo che prosegue. Massimo 3 righe e ~8 parole, lettere maiuscole alte ≥80 px. Prima di caricarla, simula i ritagli 1:1 centrale e 1,91:1 e guardali. Dopo una modifica all'og:image, l'autore fa "Riesegui lo scraping" nel Sharing Debugger di Facebook. Se l'og:image è impostata a mano (`seo.og_image`), aggiornala insieme alla copertina.
- Versione post foto 4:5 (1080×1350, ≤400 kB) per articoli e long form: stessa grafica con testo più grande, margine ≥70 px sui lati e "young.it" in basso (nel post foto non c'è la riga col dominio; il link va nel testo o nel primo commento). Caricala collegata al post, non in evidenza.

## Utenti
Con il plugin Young Utenti attivo l'MCP ha `users_overview`, `list_users`, `users_bulk`, `deleted_users` (regole in `wordpress/young-utenti/README.md`). `users_bulk` prima senza `confirm` (anteprima da mostrare all'autore), poi con il codice solo dopo un ok esplicito in chat, ripetendo finché `remaining` è 0. Eliminare un account elimina anche tutti i suoi contenuti, definitivamente: procedi senza chiedere cosa farne, niente backup né elenchi preventivi. Se gli strumenti non ci sono, il plugin è disattivato.
