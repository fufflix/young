# Young Utenti — plugin WordPress

Gestione degli utenti di young.it **in blocco, con comandi in chat**: aggiunge al server Young MCP gli strumenti per cercare, classificare e modificare o eliminare gli account. Richiede Young MCP 1.3 o successivo. **Da disattivare a pulizia finita**: gli strumenti spariscono, Young MCP continua a funzionare.

Nato dopo il caso del 27/11/2026: l'account `locardeals`, creato quando la registrazione era aperta, inviava in revisione pezzi di spam SEO (link a domini russi e di gioco d'azzardo) e da marzo 2026 creava bozze "test" ogni due giorni: un programma automatico.

## Strumenti MCP

| Strumento | Cosa fa | Scrive? |
|---|---|---|
| `users_overview` | Conteggi per ruolo e per gruppo, sottoscrittori plausibili con dominio .it, domini email più frequenti | no |
| `list_users` | Cerca e filtra gli account, con gruppo e motivo della classificazione | no |
| `users_bulk` | Azione in blocco: `delete`, `set_role`, `add_role`, `remove_role`, `revoke_app_passwords`, `logout` | sì |
| `deleted_users` | Registro degli account eliminati (dati principali, data, codice operazione) | no |

Filtri, combinabili: `ids`, `role` (`none` = senza ruolo), `group`, `search`, `domain` (esatto o suffisso come `.ru`), `reason_contains`, `registered_after`/`registered_before`, `has_published`, `inactive_since` (nessun articolo pubblicato da quella data).

`users_bulk` lavora in due passaggi: senza `confirm` restituisce l'**anteprima** (quanti account, esempi, contenuti online coinvolti) e un codice; con `confirm` esegue a lotti di 100, da richiamare con lo stesso codice finché `remaining` è 0. Serve almeno un filtro.

Regole fisse:

- mai toccati: **Amministratori**, l'account dell'AI, gli utenti dei token Young MCP;
- il ruolo **administrator non si assegna**;
- **eliminare un account elimina anche i suoi contenuti**, senza domande: articoli e pagine nel **Cestino** (recuperabili per 30 giorni), media eliminati. In alternativa `content=reassign` con `reassign_to` passa i contenuti a un altro utente;
- ogni account eliminato resta nel registro `deleted_users`; ogni lotto finisce nel log di Young MCP.

## Classificazione automatica

| Gruppo | Regola |
|---|---|
| `spam` | sottoscrittori o senza ruolo chiaramente bot o spammer: caratteri cirillici o di altri alfabeti non latini, emoji o simboli nel nome, email russa o ex URSS (.ru, .su, .рф, .by, .kz, Yandex), casella usa e getta, parole di spam (casino, viagra, crypto…), email non valida. **Anche se hanno articoli pubblicati.** |
| `sospetto` | segnali deboli: nome utente o email senza senso, 5+ cifre di fila, sito web compilato, dominio estero non di webmail senza nome e cognome plausibili |
| `plausibile` | tutti gli altri sottoscrittori: persone vere, italiane o no, con qualunque dominio |
| `controllo` | ruoli di scrittura senza nulla online, sottoscrittori con bozze o media |
| `protetto` | Amministratori, Editori, chi ha contenuti online (non spam), l'account dell'AI |

## Utenti → Pulizia spam

La stessa classificazione in una pagina per gli Amministratori: conteggi, domini, esempi con il motivo, CSV di ogni gruppo (si apre in Excel), eliminazione in blocco o degli account spuntati con la parola ELIMINA.

## Installazione

1. Aggiorna prima **Young MCP alla 1.3** (contiene l'aggancio per questi strumenti).
2. Scarica `young-utenti.zip` (artifact del workflow **Plugin Young Utenti**, oppure zippa `wordpress/young-utenti`).
3. WordPress → Plugin → Aggiungi nuovo → Carica plugin → attiva.
4. A pulizia finita: Plugin → Young Utenti → Disattiva.

Fare un backup completo del database prima delle eliminazioni: gli account eliminati non si recuperano (i contenuti sì, dal Cestino, per 30 giorni).
