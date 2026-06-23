# Changelog

## [0.2.8] - 2026-06-23

### Aggiunto
- Opzione avanzata per forzare il cambio chiave streaming/profilo OBS anche se la diretta è in `testing` o `live`.
- Consenso esplicito obbligatorio per la forzatura.
- Log con livello warning per il cambio chiave forzato.

## [0.2.7] - 2026-06-23

### Aggiunto
- Cambio chiave streaming/profilo OBS da **In diretta ora → Gestisci diretta**.
- Nuovo bind della diretta alla chiave scelta tramite API YouTube.

## [0.2.6] - 2026-06-23

### Aggiunto
- Ordine menu sidebar definitivo.
- Fascia rossa superiore con nome plugin e versione.
- Campi data/ora con selettore `datetime-local` e `time`.

### Modificato
- Gestione dell’opzione “Imposta la riproduzione della trasmissione dal vivo come non in elenco al termine dello streaming”.

## [0.2.5] - 2026-06-23

### Aggiunto
- Opzioni auto start, auto stop, DVR e unlisted al termine.
- Selezione playlist.
- Selezione/caricamento/rimozione miniatura da libreria media WordPress.
- Anteprima miniatura.
- Upload miniatura su YouTube.

## [0.2.4] - 2026-06-23

### Aggiunto
- Eliminazione dirette programmate da **In diretta ora**.
- Chiamata `liveBroadcasts.delete`.
- Rimozione dal database locale.
- Blocco eliminazione per dirette `testing` o `live`.

## [0.2.3] - 2026-06-23

### Corretto
- Sincronizzazione dirette YouTube: rimosso uso incompatibile di `mine=true` con `broadcastStatus`.

## [0.2.2] - 2026-06-23

### Aggiunto
- Sincronizzazione chiavi streaming da YouTube.
- Sincronizzazione dirette programmate/attive da YouTube.
- Pulsanti manuali di sincronizzazione.
- Limite sync automatico ogni 120 secondi.

## [0.2.1] - 2026-06-23

### Aggiunto
- Istruzioni operative nella pagina impostazioni canale per configurare Google Cloud OAuth.

## [0.2.0] - 2026-06-23

### Aggiunto
- Tendina categorie YouTube descrittive.
- Separazione tra **Dirette ricorrenti** e **Nuova diretta ricorrente**.
- Pagina **Nuova diretta**.
- Badge stato regole ricorrenti.

## [0.1.0] - 2026-06-23

### Aggiunto
- Prima versione tecnica installabile.
- OAuth YouTube.
- Default dirette.
- Chiavi streaming.
- Dirette ricorrenti.
- Console live con test/live/stop.
- Log diagnostico.

## [0.2.9] - Scartata

### Non usare
- Release annullata.
- Tentava di simulare la rigenerazione della stream key creando/eliminando liveStream.
- La funzione è stata esclusa perché YouTube non espone pubblicamente via API il comando “Reimposta” di YouTube Studio.
