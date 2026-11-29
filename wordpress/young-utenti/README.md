# Young Utenti — plugin WordPress

Mette in sicurezza gli account di young.it e ripulisce quelli di spam.

Nato dopo il caso del 27/11/2026: l'account `locardeals`, creato quando la registrazione era aperta, inviava in revisione pezzi di spam SEO (link a domini russi e di gioco d'azzardo) e da marzo 2026 creava bozze "test" ogni due giorni: un programma automatico, non una persona.

## Regole sempre attive

Valgono finché il plugin è attivo. Non scrivono nulla nei ruoli del database: disattivandolo tornano le regole di prima.

- **Gerarchia editoriale.** Pubblica solo chi può modificare gli articoli altrui: **Editori e Amministratori**. Autori, Blogger, Collaboratori e qualunque altro ruolo di scrittura possono solo scrivere articoli, caricare immagini, modificare ed eliminare **le proprie bozze e i propri pezzi in attesa**, e inviarli in revisione. Non possono pubblicare, programmare, toccare un pezzo già pubblicato (nemmeno il proprio), creare pagine, gestire categorie, commenti, utenti, menu o impostazioni.
- **Ruolo "Autore storico (nessun accesso)"**: per chi non scrive più. Articoli e firma restano online, l'account non può fare nulla.
- **Registrazione chiusa** anche se qualcuno riattiva "Chiunque può registrarsi"; ruolo predefinito Sottoscrittore.
- **Password per le applicazioni solo a Editori e Amministratori**: è la porta dei programmi di pubblicazione automatica. Quelle già create dagli altri smettono subito di funzionare.

## Utenti → Pulizia spam (solo Amministratori)

| Gruppo | Regola | Azione |
|---|---|---|
| **Stranieri e spam** | sottoscrittori (o senza ruolo) con un segnale di spam (nome in cirillico o altri alfabeti non latini, sito web compilato, 5+ cifre di fila nell'email, email non valida) o con dominio estero | eliminazione in blocco |
| **Webmail internazionali** | gmail.com, hotmail.com, outlook.com, yahoo.com e simili senza segnali di spam: dall'indirizzo non si capisce la nazionalità | eliminazione in blocco, a parte |
| **Italiani** | dominio .it (libero.it, virgilio.it, alice.it, tiscali.it, gmail.it, hotmail.it…) o provider italiani su .com, senza segnali di spam | restano |
| **Da controllare** | ruoli di scrittura senza nulla di pubblicato (es. `locardeals`), sottoscrittori con bozze o media | uno per uno; i loro pezzi non pubblicati vanno nel Cestino |
| **Protetti** | Amministratori, Editori, chi ha almeno un contenuto online, l'amministratore collegato, gli utenti dei token Young MCP | mai toccati |

La pagina mostra anche i domini email più frequenti con la loro classificazione e la panoramica di chi ha un ruolo di scrittura, ordinata per data dell'ultimo articolo pubblicato.

Sicurezze: CSV del gruppo da scaricare prima (punto e virgola, si apre in Excel, con il motivo della classificazione di ogni account), parola **ELIMINA**, ricontrollo di ogni account subito prima della cancellazione, registro delle operazioni.

L'eliminazione degli account **non si annulla**: fare prima un backup completo del database dal pannello dell'hosting.

## Installazione

1. Scarica `young-utenti.zip` (artifact del workflow **Plugin Young Utenti** su GitHub Actions, oppure zippa la cartella `wordpress/young-utenti`).
2. WordPress → Plugin → Aggiungi nuovo → Carica plugin → attiva (per aggiornare: carica lo zip nuovo e scegli "Sostituisci quello attuale").
3. Utenti → Pulizia spam.
