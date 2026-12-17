# PA – Albo Pretorio on line · plugin per WordPress

![WordPress](https://img.shields.io/badge/WordPress-plugin-21759B?logo=wordpress&logoColor=white)
![Versione](https://img.shields.io/badge/versione-2.4.0-0066cc)
![Richiede](https://img.shields.io/badge/richiede-TablePress-2a7a3b)
![PA](https://img.shields.io/badge/per-Pubbliche%20Amministrazioni-003a75)

**PA – Albo Pretorio on line** è un **plugin per WordPress** pensato per **Comuni, IPAB e altri enti pubblici** che pubblicano l'Albo Pretorio on line sul proprio sito istituzionale.

Gli atti si inseriscono in una normale tabella di **TablePress**. Il plugin:
- **calcola da solo la data di fine pubblicazione**, secondo i giorni preimpostati (ad esempio **15** per gli atti ordinari e **30** per il conto consuntivo)
- mostra a tutti lo **stato di ogni atto**
- toglie gli allegati quando la pubblicazione è finita
- genera la **relata di pubblicazione** da stampare e firmare

> 🆓 Serve anche **TablePress**, un plugin **gratuito** che si installa direttamente dal pannello di WordPress. La versione gratis è sufficiente.

📦 **[Scarica il plugin (.zip)](https://github.com/TANO82D/pa-albo-pretorio/raw/main/pa-albo-pretorio.zip)**

---

## Indice

1. [Come funziona il calcolo dei giorni](#1-come-funziona-il-calcolo-dei-giorni)
2. [Come si usa (passo per passo)](#2-come-si-usa-passo-per-passo)
3. [Cosa vedono i cittadini](#3-cosa-vedono-i-cittadini)
4. [La relata di pubblicazione](#4-la-relata-di-pubblicazione)
5. [Personalizzazione per ogni ente](#5-personalizzazione-per-ogni-ente)
6. [Requisiti e installazione](#6-requisiti-e-installazione)
7. [Altre funzioni](#7-altre-funzioni)
8. [Domande frequenti](#8-domande-frequenti)
9. [Schermate del plugin installato](#9-schermate-del-plugin-installato)

---

## 1. Come funziona il calcolo dei giorni

![Come viene calcolata la data di ritiro](img/flusso-calcolo.svg)

> ### ⚠️ Regola d'oro: la data di fine pubblicazione (ritiro) va lasciata VUOTA
> Inserisci solo la **data di pubblicazione**. Quando salvi la tabella il plugin calcola la **data di ritiro** e la scrive nella cella.

### I giorni preimpostati

Il plugin conta **giorni consecutivi, compreso il giorno di pubblicazione**:

> **data di ritiro = data di pubblicazione + (giorni − 1)**

| Tipo di atto | Giorni | Pubblicazione | Ritiro calcolato |
|---|---|---|---|
| Atto ordinario (delibere, determine, avvisi…) | **15** *(giorni ordinari)* | 12/01/2027 | **26/01/2027** |
| Atto con oggetto che contiene *"conto consuntivo"* | **30** *(regola per tipologia)* | 12/01/2027 | **10/02/2027** |
| Durata scritta a mano nella cella: `45` o `45 gg` | **45** | 12/01/2027 | **25/02/2027** |

### Come sceglie il plugin quanti giorni usare

1. **Hai scritto un numero di giorni nella cella del ritiro?** (es. `30`, `30 gg`, `45 giorni`)
   → usa quel numero.
2. **L'oggetto dell'atto contiene il testo di una regola per tipologia?** (es. l'oggetto "Approvazione **conto consuntivo** 2026" con la regola `conto consuntivo = 30`)
   → usa i giorni di quella regola. Se corrispondono più regole vale la prima dell'elenco. Maiuscole, minuscole, trattini e spazi non contano.
3. **Altrimenti** → usa i **giorni ordinari**, preimpostati a **15**.

Le regole e i giorni ordinari si cambiano in **Albo Pretorio › Impostazioni** (vedi il [punto 5](#5-personalizzazione-per-ogni-ente)). La regola `conto consuntivo = 30` è già presente all'installazione.

### E se la data di ritiro è già scritta?

- **Data completa** (es. `21/12/2026`): il plugin **non la tocca**, perché la considera un dato storico già registrato.
- **Periodo più breve di quello previsto** (es. 10 giorni invece di 15) o **ritiro precedente alla pubblicazione**: l'atto risulta **"Date da verificare"**. Compare nell'elenco delle anomalie in Impostazioni e la relata non si stampa finché la data non viene corretta.
- **Periodo più lungo del minimo**: è sempre ammesso.

---

## 2. Come si usa (passo per passo)

### Una volta sola: preparare la tabella

1. In **TablePress › Aggiungi nuova tabella**, crea la tabella dell'Albo (ad esempio *"Albo Pretorio 2027"*).
2. Nella **prima riga** scrivi i titoli delle colonne. Il plugin le riconosce dal nome, in qualsiasi ordine:

   | N° | DATA | PUBBLICAZIONE | RITIRO | OGGETTO | ATTO |
   |---|---|---|---|---|---|

   - **N°**: numero dell'atto (riconosce anche *N.*, *Nr*, *Numero*, *Registro*)
   - **DATA**: data di adozione dell'atto
   - **PUBBLICAZIONE**: primo giorno di pubblicazione (anche *Affissione*, *Inizio*)
   - **RITIRO**: ultimo giorno di pubblicazione (anche *Scadenza*, *Defissione*, *Fine pubblicazione*). **Da lasciare vuota.**
   - **OGGETTO**: oggetto dell'atto (anche *Titolo*, *Descrizione*)
   - **ATTO**: link al PDF. **Deve essere sempre l'ultima colonna.**
3. Annota l'**ID** della tabella (es. `7`) e inseriscilo in **Albo Pretorio › Impostazioni › Tabelle TablePress dell'Albo**.
4. Crea la pagina dell'Albo nel sito e inserisci lo shortcode:

   ```
   [albo_pretorio tabella="7" titolo="Albo Pretorio 2027" sottotitolo="Delibere 2027"]
   ```

### Ogni volta che pubblichi un atto

1. Apri la tabella in **TablePress** e aggiungi una riga.
2. Compila **N°**, **DATA**, **PUBBLICAZIONE** (formato `gg/mm/aaaa`), **OGGETTO** e il link al PDF in **ATTO**.
3. **Lascia vuota la colonna RITIRO.**
4. Premi **Salva modifiche**: la data di ritiro compare nella cella, calcolata con 15, 30 o i giorni previsti.

**Prima del salvataggio:** la colonna RITIRO dell'atto 47-2026 è vuota.

![Tabella TablePress prima del salvataggio: data di ritiro vuota](img/screenshot/02-tabella-prima.png)

**Dopo il salvataggio:** il plugin ha scritto da solo la data di ritiro, 01/01/2027, cioè 15 giorni dal 18/12/2026.

![Tabella TablePress dopo il salvataggio: data di ritiro calcolata](img/screenshot/03-tabella-dopo.png)

> 💡 Per una durata diversa solo per quell'atto, scrivi nella cella RITIRO il numero di giorni (es. `60`). Al salvataggio diventa la data corrispondente.

---

## 3. Cosa vedono i cittadini

![Tabella dell'Albo Pretorio nel sito pubblico](img/screenshot/07-sito-pubblico.png)

Nel sito pubblico il plugin aggiunge alla tabella la colonna **STATO**:

| Stato | Significato | Allegato |
|---|---|---|
| 🟢 **In pubblicazione** · *fino al…* | L'atto è nel periodo di pubblicazione | Scaricabile |
| 🟠 **Dal…** | Pubblicazione programmata per una data futura | Visibile |
| ⚪ **Pubblicazione conclusa** | Il periodo è terminato | **Non più scaricabile**: resta solo l'oggetto |
| 🔴 **Date da verificare** | Date incoerenti, da correggere | Non scaricabile |

Lo stato si aggiorna da solo ogni giorno, senza nessun intervento. Il pulsante **"Stampa l'elenco"** stampa la tabella con l'intestazione dell'ente.

---

## 4. La relata di pubblicazione

![Elenco delle relate nel pannello di WordPress](img/screenshot/04-relate.png)

Dal menu **Albo Pretorio › Relate di pubblicazione** (nell'area riservata di WordPress) trovi l'elenco di tutti gli atti. Per ognuno vedi:
- periodo di pubblicazione
- stato
- numero di download
- il pulsante **Stampa relata**

La relata:
- si apre in una pagina pronta per la **stampa in A4** o per il **salvataggio in PDF**
- riporta **logo e dati dell'ente**, il riferimento all'**art. 32 della Legge 69/2009**, i dati dell'atto, il periodo e la durata effettiva
- è firmata con **nome e qualifica del responsabile** indicati nelle impostazioni
- usa automaticamente *"Il sottoscritto"* o *"La sottoscritta"* (riconosce Dott.ssa, Sig.ra, Avv.ta…)
- è **definitiva** a pubblicazione conclusa; **durante** la pubblicazione si può stampare una relata con il **periodo previsto**
- è visibile **solo agli utenti che hanno accesso al pannello**, mai al pubblico

![Relata di pubblicazione pronta per la stampa](img/screenshot/06-relata.png)

---

## 5. Personalizzazione per ogni ente

![Pagina delle impostazioni del plugin](img/screenshot/05-impostazioni.png)

Ogni ente adatta il plugin **al proprio sito e ai propri amministratori** dal menu **Albo Pretorio › Impostazioni**, senza modificare il codice:

| Impostazione | A cosa serve | Esempio |
|---|---|---|
| **Tabelle TablePress dell'Albo** | Quali tabelle sono dell'Albo | `7, 9` |
| **Giorni di pubblicazione ordinari** | Durata standard | `15` |
| **Durata per tipologia di atto** | Regole speciali, una per riga | `conto consuntivo = 30` |
| **Qualifica del firmatario** | Ruolo di chi firma la relata | `Il Segretario Comunale` |
| **Nome del Responsabile** | Chi firma la relata | `Dott.ssa Maria Rossi` |
| **Luogo** | Città accanto alla data della relata | `Roma` |
| **Tipo di atto nella relata** | Come viene chiamato l'atto | `Deliberazione della Giunta Comunale`, `Determinazione` |
| **Dati dell'Ente** | Indirizzo, C.F. e PEC nell'intestazione | `P.zza Municipio 1 – Roma · C.F. … · PEC …` |
| **Contatore visite** | Mostra "Visite: N" sotto gli articoli | attivo / disattivo |
| **Vecchi indirizzi dell'Albo** | Reindirizza i link del vecchio Albo | `/albo-vecchio/ = /albo-pretorio/` |

**Nome e logo** dell'ente nella relata sono quelli del sito WordPress (*Impostazioni › Generali* e logo del tema). Se il campo *Dati dell'Ente* è vuoto, il plugin usa quelli del tema **ItaliaWP3**, se presenti.

**Chi può fare cosa**

| Ruolo WordPress | Può |
|---|---|
| **Amministratore** | Modificare le impostazioni, gestire le tabelle, stampare le relate |
| **Editore / Autore** (chi può modificare gli articoli) | Inserire gli atti nelle tabelle, vedere e stampare le relate |
| **Visitatore** | Consultare l'Albo e scaricare gli atti in pubblicazione |

---

## 6. Requisiti e installazione

**Requisiti**
- **WordPress 6.5** o superiore
- Plugin **[TablePress](https://wordpress.org/plugins/tablepress/)** installato e attivo. È **gratuito**: si installa da *Plugin › Aggiungi nuovo* cercando "TablePress". Le versioni a pagamento (Pro e Max) **non servono**.
- **PHP 7.4** o superiore
- Pensato per i temi per la PA basati su Bootstrap (**ItaliaWP2**, **ItaliaWP3**…), ma funziona con qualsiasi tema

**Installazione**
1. Se non c'è già, installa e attiva **TablePress**, che è gratuito: *Plugin › Aggiungi nuovo* → cerca "TablePress" → *Installa ora* → *Attiva*.
2. Scarica **[pa-albo-pretorio.zip](https://github.com/TANO82D/pa-albo-pretorio/raw/main/pa-albo-pretorio.zip)**.
3. In WordPress vai su **Plugin › Aggiungi nuovo › Carica plugin**, scegli il file .zip e clicca **Installa ora**, poi **Attiva**.
4. Vai su **Albo Pretorio › Impostazioni**, inserisci gli ID delle tabelle e i dati dell'ente, poi salva.
5. Inserisci lo shortcode `[albo_pretorio tabella="ID"]` nella pagina dell'Albo.

Dopo l'installazione il plugin compare nell'elenco dei plugin, insieme a TablePress, e nel menu a sinistra appare la voce **Albo Pretorio**:

![Il plugin installato nell'elenco dei plugin di WordPress](img/screenshot/01-plugin-installato.png)

---

## 7. Altre funzioni

- **Contatore dei download** di ogni atto e **contatore delle visite** delle pagine. Non usa cookie, IP o dati personali, quindi è conforme al GDPR. Non conta i bot e gli utenti collegati, e funziona anche con la cache attiva.
- **Elenco delle anomalie** in Impostazioni: atti senza data di pubblicazione o con date incoerenti, con la data minima corretta suggerita.
- **Pagina dell'Albo a tutta larghezza** e stampa ottimizzata dell'elenco.
- **Aggiornamento dalla versione precedente** (*IPAB – Albo Pretorio*): impostazioni e contatori vengono copiati in automatico una sola volta. I dati vecchi non vengono cancellati.

---

## 8. Domande frequenti

**Ho salvato ma la data di ritiro non compare.**
Controlla tre cose:
- l'ID della tabella è inserito in *Impostazioni*
- la data di pubblicazione è nel formato `gg/mm/aaaa`
- la cella RITIRO è davvero vuota

**Un atto deve restare pubblicato 30 giorni ma non è un conto consuntivo.**
Hai due possibilità:
- scrivi `30` nella cella RITIRO prima di salvare
- aggiungi una regola in Impostazioni, ad esempio `avviso d'asta = 30`

**Posso cambiare i 15 giorni ordinari?**
Sì: *Albo Pretorio › Impostazioni › Giorni di pubblicazione ordinari*. Il nuovo valore vale per le date calcolate da quel momento. Le date già scritte non cambiano.

**Perché non riesco a stampare la relata di un atto?**
La relata è disponibile dal primo giorno di pubblicazione, e non per gli atti con *Date da verificare*. Correggi la data nella tabella e riprova.

---

## 9. Schermate del plugin installato

Le schermate vengono da un sito WordPress di prova (*Comune di Esempio*) con il plugin installato e **dati di esempio**. Il pannello è in inglese perché il sito di prova non ha la lingua italiana. Sul vostro sito in italiano le voci di WordPress e TablePress saranno tradotte, mentre le pagine del plugin sono già in italiano.

| Schermata | Dove si trova |
|---|---|
| [Plugin installato](img/screenshot/01-plugin-installato.png) | *Plugin › Plugin installati* |
| [Tabella prima del salvataggio](img/screenshot/02-tabella-prima.png) | *TablePress › Modifica tabella* |
| [Tabella dopo il salvataggio](img/screenshot/03-tabella-dopo.png) | *TablePress › Modifica tabella* |
| [Relate di pubblicazione](img/screenshot/04-relate.png) | *Albo Pretorio › Relate di pubblicazione* |
| [Impostazioni e date da verificare](img/screenshot/05-impostazioni.png) | *Albo Pretorio › Impostazioni* |
| [Relata stampabile](img/screenshot/06-relata.png) | pulsante *Stampa relata* |
| [Albo nel sito pubblico](img/screenshot/07-sito-pubblico.png) | pagina con lo shortcode `[albo_pretorio]` |

---

**Autore:** Gaetano D'Andrea · Segnalazioni e suggerimenti: apri una [Issue](https://github.com/TANO82D/pa-albo-pretorio/issues)
