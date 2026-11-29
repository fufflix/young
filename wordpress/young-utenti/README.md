# Young Utenti — plugin WordPress

Mette in sicurezza gli account di young.it e ripulisce in blocco quelli di spam.

Nato dopo il caso del 27/11/2026: l'account `locardeals`, creato quando la registrazione era aperta, inviava in revisione pezzi di spam SEO (link a domini russi e di gioco d'azzardo) e da marzo 2026 creava bozze "test" ogni due giorni: un programma automatico, non una persona.

## Cosa fa sempre (appena attivato)

- **Registrazione chiusa**: "Chiunque può registrarsi" resta spento anche se qualcuno lo riattiva.
- **Ruolo predefinito Sottoscrittore** per gli account creati a mano.
- **Password per le applicazioni solo a Editori e Amministratori**: è la porta che usano i programmi di pubblicazione automatica. Le password già create da Collaboratori, Autori e Sottoscrittori smettono subito di funzionare.

## Utenti → Pulizia spam (solo Amministratori)

Divide tutti gli account in tre gruppi:

| Gruppo | Regola | Cosa si può fare |
|---|---|---|
| **Spam** | nessun ruolo o solo Sottoscrittore, zero contenuti di qualsiasi tipo, zero commenti approvati | eliminazione in blocco, a lotti di 50 |
| **Da controllare** | tutto il resto non protetto: Collaboratori/Autori senza nulla di pubblicato, account con bozze, pezzi in attesa o media | eliminazione solo degli account spuntati; i loro contenuti non pubblicati vanno nel Cestino |
| **Protetti** | Amministratori, Editori e ruoli che modificano articoli altrui, chi ha almeno un contenuto pubblicato/programmato/privato, l'amministratore collegato, gli utenti dei token Young MCP | mai toccati |

Sicurezze:

- prima di eliminare un gruppo bisogna **scaricarne il CSV** (separato da punto e virgola, si apre in Excel) e scrivere **ELIMINA**;
- subito prima di cancellare, ogni singolo account viene **ricontrollato**: se nel frattempo ha pubblicato o ha cambiato ruolo, viene saltato;
- registro delle operazioni in fondo alla pagina.

L'eliminazione degli account **non si annulla**: fare prima un backup completo del database dal pannello dell'hosting.

## Installazione

1. Scarica `young-utenti.zip` (artifact del workflow **Plugin Young Utenti** su GitHub Actions, oppure zippa la cartella `wordpress/young-utenti`).
2. WordPress → Plugin → Aggiungi nuovo → Carica plugin → attiva.
3. Utenti → Pulizia spam.

Finita la pulizia il plugin va lasciato attivo: le tre regole di sicurezza valgono solo finché è attivo.
