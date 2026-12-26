# PA – Albo Pretorio on line · plugin per WordPress

![WordPress](https://img.shields.io/badge/WordPress-plugin-21759B?logo=wordpress&logoColor=white)
![Versione](https://img.shields.io/badge/versione-3.1.0-0066cc)
![Richiede](https://img.shields.io/badge/richiede-TablePress%20(gratuito)-2a7a3b)
![PA](https://img.shields.io/badge/per-Pubbliche%20Amministrazioni-003a75)
![Licenza](https://img.shields.io/badge/licenza-GPLv2%20o%20successiva-5a3d8a)

**PA – Albo Pretorio on line** è un **plugin per WordPress** pensato per **Comuni, IPAB e altri enti pubblici** che pubblicano l'Albo Pretorio on line sul proprio sito istituzionale.

Gli atti si inseriscono in una normale tabella di **TablePress**. Il plugin:
- **calcola da solo la data di fine pubblicazione**, secondo i giorni preimpostati (ad esempio **15** per gli atti ordinari e **30** per il conto consuntivo)
- **proroga automaticamente** gli atti se il servizio di pubblicazione si è interrotto
- gestisce l'**annullamento** degli atti, con data e motivazione
- mostra a tutti lo **stato di ogni atto** e toglie gli allegati quando la pubblicazione è finita
- genera la **relata** e l'**avviso di pubblicazione** da stampare e firmare, con l'**impronta SHA-256** del documento pubblicato
- può mostrare l'**albo corrente** (solo atti in pubblicazione) e l'**albo storico** su pagine diverse
- permette di **caricare gli atti dal pannello** e di **programmarne la pubblicazione**: un atto con data futura resta nascosto e compare da solo quel giorno, anche se sei in ferie
- **protegge gli allegati**: i documenti degli atti conclusi, programmati o annullati non si aprono nemmeno conoscendo l'indirizzo diretto del file
- assegna il **numero di registro dell'Albo** e **blocca l'atto** dopo il primo giorno di pubblicazione
- tiene un **registro delle operazioni**: chi ha fatto cosa e quando
- usa sempre la **data e l'ora italiana** e corregge da solo l'orologio del server, se è sbagliato

> 🆓 Serve anche **TablePress**, un plugin **gratuito** che si installa direttamente dal pannello di WordPress. La versione gratis è sufficiente.

📦 **[Scarica il plugin (.zip)](https://github.com/TANO82D/pa-albo-pretorio/raw/main/pa-albo-pretorio.zip)**

---

## Indice

1. [Come funziona il calcolo dei giorni](#1-come-funziona-il-calcolo-dei-giorni)
2. [Come si usa (passo per passo)](#2-come-si-usa-passo-per-passo)
3. [Caricare un atto e programmare la pubblicazione](#3-caricare-un-atto-e-programmare-la-pubblicazione)
4. [Cosa vedono i cittadini](#4-cosa-vedono-i-cittadini)
5. [Albo corrente e albo storico](#5-albo-corrente-e-albo-storico)
6. [Relata e avviso di pubblicazione](#6-relata-e-avviso-di-pubblicazione)
7. [Impronta SHA-256 dei documenti](#7-impronta-sha-256-dei-documenti)
8. [Interruzione del servizio: proroga automatica](#8-interruzione-del-servizio-proroga-automatica)
9. [Annullamento di un atto](#9-annullamento-di-un-atto)
10. [Registro, blocco e protezione dei documenti](#10-registro-blocco-e-protezione-dei-documenti)
11. [Data e ora italiana](#11-data-e-ora-italiana)
12. [Personalizzazione per ogni ente](#12-personalizzazione-per-ogni-ente)
13. [Requisiti e installazione](#13-requisiti-e-installazione)
14. [Altre funzioni](#14-altre-funzioni)
15. [Domande frequenti](#15-domande-frequenti)
16. [Schermate e novità](#16-schermate-e-novità)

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

Le regole e i giorni ordinari si cambiano in **Albo Pretorio › Impostazioni** (vedi il [punto 12](#12-personalizzazione-per-ogni-ente)). La regola `conto consuntivo = 30` è già presente all'installazione.

### E se la data di ritiro è già scritta?

- **Data completa** (es. `21/12/2026`): il plugin **non la tocca**: vale quella che hai scritto.
- **Periodo più breve di quello previsto** (es. 10 giorni invece di 15) o **ritiro precedente alla pubblicazione**: l'atto risulta **"Date da verificare"**. Compare nell'elenco in Impostazioni, e relata e avviso non si stampano finché la data non viene corretta.
- **Periodo più lungo del minimo**: è sempre ammesso.

---

## 2. Come si usa (passo per passo)

### Una volta sola: preparare la tabella

1. In **TablePress › Aggiungi nuova tabella**, crea la tabella dell'Albo (ad esempio *"Albo Pretorio 2027"*).
2. Nella **prima riga** scrivi i titoli delle colonne. Il plugin le riconosce dal nome, in qualsiasi ordine:

   | N° | DATA | PUBBLICAZIONE | RITIRO | OGGETTO | ANNULLAMENTO *(facoltativa)* | ATTO |
   |---|---|---|---|---|---|---|

   - **N°**: numero dell'atto (riconosce anche *N.*, *Nr*, *Numero*, *Registro*)
   - **DATA**: data di adozione dell'atto
   - **PUBBLICAZIONE**: primo giorno di pubblicazione (anche *Affissione*, *Inizio*)
   - **RITIRO**: ultimo giorno di pubblicazione (anche *Scadenza*, *Defissione*, *Fine pubblicazione*). **Da lasciare vuota.**
   - **OGGETTO**: oggetto dell'atto (anche *Titolo*, *Descrizione*)
   - **ANNULLAMENTO**: *facoltativa*, serve se vuoi annullare gli atti scrivendo nella tabella; si può farlo anche dalla scheda dell'atto (vedi il [punto 9](#9-annullamento-di-un-atto)). Nel sito pubblico questa colonna non si vede.
   - **ATTO**: link al PDF. **Deve essere sempre l'ultima colonna.**
3. Annota l'**ID** della tabella (es. `7`) e inseriscilo in **Albo Pretorio › Impostazioni › Tabelle TablePress dell'Albo**.
4. Crea la pagina dell'Albo nel sito e inserisci lo shortcode:

   ```
   [albo_pretorio tabella="7" titolo="Albo Pretorio 2027" sottotitolo="Delibere 2027"]
   ```

### Ogni volta che pubblichi un atto

> 💡 Il modo più semplice è la pagina **Albo Pretorio › Nuovo atto** (vedi il [punto 3](#3-caricare-un-atto-e-programmare-la-pubblicazione)): carichi il PDF, compili i campi e il plugin aggiunge la riga alla tabella. In alternativa puoi lavorare direttamente in TablePress:

1. Carica il PDF in **Media** e copia il link.
2. Apri la tabella in **TablePress** e aggiungi una riga.
3. Compila **N°**, **DATA**, **PUBBLICAZIONE** (formato `gg/mm/aaaa`), **OGGETTO** e il link al PDF in **ATTO**.
4. **Lascia vuota la colonna RITIRO.**
5. Premi **Salva modifiche**: la data di ritiro compare nella cella, calcolata con 15, 30 o i giorni previsti. Nello stesso momento il plugin registra l'**impronta SHA-256** del PDF e, il giorno della pubblicazione, assegna il **numero di registro**.

> 🔒 **Fino a mezzanotte del primo giorno di pubblicazione** puoi correggere l'atto liberamente. Dopo è bloccato (vedi il [punto 10](#10-registro-blocco-e-protezione-dei-documenti)).

> 💡 Per una durata diversa solo per quell'atto, scrivi nella cella RITIRO il numero di giorni (es. `60`). Al salvataggio diventa la data corrispondente.

**Prima del salvataggio:** la colonna RITIRO dell'atto 47-2026 è vuota.

![Tabella TablePress prima del salvataggio: data di ritiro vuota](img/screenshot/02-tabella-prima.png)

**Dopo il salvataggio:** il plugin ha scritto da solo la data di ritiro, 01/01/2027, cioè 15 giorni dal 18/12/2026. Nella colonna ANNULLAMENTO si vede l'atto 45-2026 annullato, con la data aggiunta automaticamente.

![Tabella TablePress dopo il salvataggio: data di ritiro calcolata](img/screenshot/03-tabella-dopo.png)

---

## 3. Caricare un atto e programmare la pubblicazione

Dal menu **Albo Pretorio › Nuovo atto** puoi inserire un atto **senza aprire TablePress**:

1. scegli la **tabella dell'Albo**;
2. scrivi **numero**, **data dell'atto** e **oggetto**;
3. scegli la **data di pubblicazione**: **oggi** per pubblicare subito, oppure una **data futura** per **programmarla**;
4. lascia vuoto **Giorni di pubblicazione** per il calcolo automatico (15, 30 o secondo le regole), oppure scrivi un numero;
5. scegli il **documento** (PDF oppure PDF firmato digitalmente **.p7m**) e premi **Carica e inserisci nell'Albo**.

Il plugin salva il file in **Media**, aggiunge la riga **in cima alla tabella**, calcola la data di ritiro e registra l'impronta SHA-256. Se il numero è già presente nella tabella, l'inserimento viene bloccato. Dopo ogni inserimento il modulo tiene tabella e data di pubblicazione, così puoi caricare subito l'atto successivo.

![Pagina Nuovo atto con l'elenco degli atti programmati](img/screenshot/12-nuovo-atto.png)

### Esempio: vado in ferie

> Sei in ferie dal **01/02** per 7 giorni, ma alcuni atti devono essere pubblicati dal **05/02**.

Prima di partire inserisci gli atti con **Data di pubblicazione 05/02/2027**. Fino al 04/02 restano **nascosti al pubblico**. Il **05/02 da mezzanotte (ora italiana)** compaiono da soli all'Albo, con l'allegato scaricabile e la data di ritiro già calcolata. Non serve che nessuno accenda il computer o intervenga.

- Sotto il modulo, l'elenco **Atti programmati** mostra tutto ciò che è in attesa, con il pulsante per stampare l'**avviso**.
- Chi accede al pannello vede gli atti programmati anche nella pagina dell'Albo, segnati come **"Programmato – visibile solo a chi accede al pannello"**, per controllarli prima della pubblicazione.
- Prima della data di inizio il documento **non si apre**, né dal link dell'Albo né dall'indirizzo diretto del file.
- Se indichi una data di pubblicazione **già passata**, l'atto viene inserito ma avviso, relata e numero di registro arrivano solo dopo la **conferma del responsabile**.
- Se preferisci che il pubblico veda in anticipo gli atti programmati (con la data di inizio ma **senza allegato**), spunta **Atti programmati** in *Impostazioni*.

![Anteprima degli atti programmati per chi accede al pannello](img/screenshot/13-anteprima-redattori.png)

> ⚠️ Se il sito usa un **plugin di cache** (WP Super Cache, W3 Total Cache, LiteSpeed…), escludi dalla cache la pagina dell'Albo, oppure imposta una scadenza della cache di poche ore. Altrimenti i visitatori potrebbero vedere la pagina del giorno prima.

---

## 4. Cosa vedono i cittadini

![Tabella dell'Albo Pretorio nel sito pubblico](img/screenshot/07-sito-pubblico.png)

Nel sito pubblico il plugin aggiunge alla tabella la colonna **STATO**:

| Stato | Significato | Allegato |
|---|---|---|
| 🟢 **In pubblicazione** · *fino al…* | L'atto è nel periodo di pubblicazione | Scaricabile |
| *(nascosto)* | Pubblicazione **programmata** per una data futura: l'atto non si vede finché non arriva il giorno di inizio | — |
| ⚪ **Pubblicazione conclusa** | Il periodo è terminato | **Non più scaricabile**: resta solo l'oggetto (oppure l'atto sparisce dall'elenco, se scegli **Atti conclusi** nelle impostazioni) |
| 🟣 **Atto annullato** · *il…* | L'atto è stato annullato; sotto compare la motivazione | Non scaricabile |
| 🔴 **Date da verificare** | Date incoerenti, da correggere | Non scaricabile |

Sotto lo stato compare il **numero di registro dell'Albo** (es. *Reg. n. 4/2026*). Se un atto è stato prorogato per un'interruzione del servizio, sotto la data di ritiro compare *"prorogato di N giorni"*.

Lo stato si aggiorna da solo ogni giorno, senza nessun intervento. Il pulsante **"Stampa l'elenco"** stampa la tabella con l'intestazione dell'ente.

---

## 5. Albo corrente e albo storico

La stessa tabella può essere mostrata in pagine diverse aggiungendo allo shortcode il parametro `mostra`:

| Shortcode | Cosa mostra |
|---|---|
| `[albo_pretorio tabella="7"]` | Tutti gli atti (predefinito) |
| `[albo_pretorio tabella="7" mostra="corso"]` | **Albo corrente**: solo gli atti in pubblicazione e quelli programmati |
| `[albo_pretorio tabella="7" mostra="storico"]` | **Albo storico**: solo gli atti conclusi e annullati |

Ad esempio puoi mettere l'albo corrente nella pagina principale dell'Albo e lo storico in una sottopagina "Archivio". Se non c'è nessun atto da mostrare, la tabella lo dice con il messaggio *"Nessun atto in pubblicazione."*

| Albo corrente (`mostra="corso"`) | Albo storico (`mostra="storico"`) |
|---|---|
| ![Albo corrente](img/screenshot/10-albo-corrente.png) | ![Albo storico](img/screenshot/11-albo-storico.png) |

---

## 6. Relata e avviso di pubblicazione

Dal menu **Albo Pretorio › Atti e relate** (nell'area riservata di WordPress) trovi l'elenco di tutti gli atti. Per ognuno vedi numero di registro, periodo di pubblicazione, stato (il lucchetto indica un atto bloccato), numero di download e i pulsanti **Scheda**, **Avviso** e **Relata**:

![Elenco delle relate nel pannello di WordPress](img/screenshot/04-relate.png)

| Pulsante | Documento | Quando è disponibile |
|---|---|---|
| **Avviso** | *Avviso di pubblicazione*: rende noto che l'atto è (o sarà) pubblicato all'Albo dal… al… | Anche **prima** dell'inizio della pubblicazione |
| **Relata (in corso)** | *Relata* con il periodo di pubblicazione previsto | **Durante** la pubblicazione |
| **Relata** | *Relata di pubblicazione* definitiva | A pubblicazione **conclusa** o dopo l'**annullamento** |

Entrambi i documenti:
- si aprono in una pagina pronta per la **stampa in A4** o per il **salvataggio in PDF**
- riportano **logo e dati dell'ente**, il riferimento all'**art. 32 della Legge 69/2009**, i dati dell'atto, il **numero di registro**, il periodo e la durata
- indicano l'eventuale **proroga per interruzione del servizio** e l'eventuale **annullamento**, con data e motivazione
- riportano nome del file e **impronta SHA-256** del documento pubblicato
- sono firmati con **nome e qualifica del responsabile** indicati nelle impostazioni, con *"Il sottoscritto"* o *"La sottoscritta"* scelto in automatico (riconosce Dott.ssa, Sig.ra, Avv.ta…)
- si basano sui **dati registrati** al momento della pubblicazione, non su quello che c'è oggi nella tabella
- li aprono **solo gli operatori e i responsabili dell'Albo**, mai il pubblico

| Relata (atto prorogato, in pubblicazione) | Avviso di pubblicazione |
|---|---|
| ![Relata di pubblicazione con proroga](img/screenshot/06-relata.png) | ![Avviso di pubblicazione](img/screenshot/09-avviso.png) |

---

## 7. Impronta SHA-256 dei documenti

L'**impronta SHA-256** è un codice di 64 caratteri calcolato sul contenuto del file. Se il file cambia anche di un solo carattere, cambia anche l'impronta. Serve a dimostrare **quale documento è stato pubblicato**.

- Il plugin la **registra al salvataggio della tabella**, la prima volta che compare l'allegato di un atto. Funziona per i PDF caricati nel sito (in *Media*).
- Compare nella **relata** e nell'**avviso**, insieme al nome e alla dimensione del file.
- Se qualcuno **sostituisce il file** con un altro allo stesso indirizzo **durante la pubblicazione**, il plugin non lo mostra al pubblico, non rilascia la relata e avvisa nel pannello, finché non torna il file originale. Se l'atto è già concluso, la relata lo segnala in rosso: *"Attenzione: il file presente oggi nel sito è diverso da quello pubblicato"*.
- Il file di un atto in pubblicazione **non si può cancellare** dalla Libreria media. Se dopo la conclusione viene cancellato dal sito, la relata riporta comunque l'impronta registrata alla pubblicazione.

> 💡 Chiunque può verificare l'impronta di un PDF scaricato. In Windows basta aprire il *Prompt dei comandi* e scrivere `certutil -hashfile nomefile.pdf SHA256`.

---

## 8. Interruzione del servizio: proroga automatica

Se l'Albo on line non è stato consultabile per qualche giorno (guasto, manutenzione…), gli atti che erano in pubblicazione in quei giorni vanno **prorogati** di altrettanti giorni.

In **Albo Pretorio › Impostazioni › Interruzioni del servizio di pubblicazione** scrivi i giorni di interruzione, **uno per riga**:

```
03/02/2027
14/12/2026 - 15/12/2026 = manutenzione straordinaria del server
```

Puoi scrivere un singolo giorno o un periodo `dal - al`, con una nota facoltativa dopo `=`. Poi:

- ogni atto il cui periodo di pubblicazione comprende quei giorni viene **prorogato automaticamente** di altrettanti giorni (es. 2 giorni di interruzione → ritiro spostato di 2 giorni);
- se la proroga fa cadere il periodo su un'altra interruzione, il plugin ne tiene conto;
- nella tabella pubblica compare *"prorogato di 2 giorni"*, e la relata lo dichiara: *"per 32 giorni consecutivi, comprensivi di 2 giorni di proroga per interruzione del servizio di pubblicazione"*, con le date e la nota dell'interruzione;
- la data scritta nella cella RITIRO **non viene modificata**: la proroga si calcola sempre dalle interruzioni. Se togli un'interruzione sbagliata, la proroga sparisce.

---

## 9. Annullamento di un atto

Un atto già bloccato lo annulla **solo il responsabile dell'Albo** (o un amministratore). Ci sono due modi, con lo stesso risultato:

- **Dalla scheda dell'atto**: *Albo Pretorio › Atti e relate › Scheda*, scrivi il **motivo** e premi **Annulla l'atto**. Se la tabella ha la colonna ANNULLAMENTO, il plugin compila anche la cella.
- **Dalla tabella**: aggiungi una colonna con titolo **`ANNULLAMENTO`**, **prima** della colonna dell'allegato (nel sito pubblico non si vede). Scrivi nella cella la **motivazione** (es. *"Errore materiale nell'oggetto: l'atto sarà ripubblicato"*) e salva: il plugin aggiunge da solo la **data di oggi** (es. `17/12/2026 – Errore materiale…`). Se l'annullamento è di un altro giorno, scrivi tu la data all'inizio della cella.

Gli operatori possono scrivere nella colonna ANNULLAMENTO solo finché l'atto non è bloccato. Dopo, il plugin rimette la cella com'era e lo segnala.

> ⚠️ Il motivo è visibile al pubblico: non scrivere dati personali.

Da quel momento:
- nel sito l'atto compare come 🟣 **Atto annullato** con data e motivazione, e **l'allegato non è più scaricabile**;
- l'atto passa nell'**albo storico**;
- la **relata** riporta in evidenza *"ATTO ANNULLATO IL…"* e la motivazione. Se l'annullamento è avvenuto durante la pubblicazione, attesta il periodo effettivo fino al giorno dell'annullamento e indica la scadenza prevista.

![Relata di un atto annullato](img/screenshot/08-relata-annullato.png)

Per **togliere un annullamento** fatto per errore, il responsabile usa **Togli l'annullamento** nella scheda oppure svuota la cella.

---

## 10. Registro, blocco e protezione dei documenti

### Numero di registro dell'Albo

Il giorno in cui inizia la pubblicazione, ogni atto riceve un **numero di registro** progressivo (es. *4/2026*), diverso dal numero dell'atto. È unico per tutte le tabelle e ogni anno riparte da 1. Compare nel sito, nella relata e nell'avviso. Se quest'anno avete già numerato altre pubblicazioni, scrivete in *Impostazioni* il **primo numero di registro** da usare.

### Blocco dopo il primo giorno

| Quando | Cosa si può fare |
|---|---|
| Prima della pubblicazione e fino a **mezzanotte del primo giorno** | Correggere liberamente l'atto nella tabella |
| **Dal giorno dopo** | L'atto è **bloccato**: se qualcuno cambia, nasconde o cancella la riga durante la pubblicazione, il plugin la rimette com'era e avvisa |
| Con lo **sblocco** del responsabile (motivo obbligatorio) | Correggere di nuovo, fino a mezzanotte |

![Scheda di un atto: dati, impronta, sblocco, annullamento e storia](img/screenshot/15-scheda-atto.png)

### Documenti accessibili solo durante la pubblicazione

Gli allegati restano nella Libreria media, ma il plugin controlla ogni richiesta: il documento di un atto **concluso, programmato o annullato** non si apre, **nemmeno dall'indirizzo diretto** del file o da un vecchio link. In *Impostazioni*, in alto, deve comparire **"Protezione degli allegati: attiva"**.

- Serve un server **Apache o compatibile** (LiteSpeed), perché il plugin scrive alcune regole in `wp-content/uploads/.htaccess`. Se il server non le applica, il pannello lo segnala.
- Se lo stesso documento è collegato anche da **un'altra pagina pubblica** del sito (ad esempio Amministrazione Trasparente), resta apribile. La scheda dell'atto lo indica.
- I file ospitati su **altri siti** non si possono proteggere e non hanno impronta.

### Registro delle operazioni

In *Albo Pretorio › Registro operazioni* trovi inserimenti, pubblicazioni, modifiche, tentativi respinti, sblocchi, annullamenti, stampe e cambi delle impostazioni, con data, ora e utente. **Verifica l'integrità** controlla che nessuna riga sia stata alterata o cancellata. Registro ed elenco degli atti si scaricano per **Excel**.

![Registro delle operazioni](img/screenshot/16-registro-operazioni.png)

> ℹ️ Chi ha accesso diretto al database può sempre alterare i dati. Il registro rende visibile la manomissione, ma non sostituisce la conservazione a norma né la firma digitale della relata.

---

## 11. Data e ora italiana

Tutte le date dell'Albo (quando inizia e finisce una pubblicazione, quando compare un atto programmato, la data delle relate) dipendono da **che giorno è oggi**. Il plugin evita gli errori dovuti ai server:

- **Fuso orario sempre italiano.** Il plugin usa sempre **Europe/Rome**, con il passaggio automatico all'**ora legale**, anche se WordPress o il server sono impostati su un altro fuso. Molti siti sono rimasti sul fuso UTC predefinito: in quel caso, senza questa correzione, il "nuovo giorno" arriverebbe all'01:00 o alle 02:00 invece che a mezzanotte.
- **Controllo dell'orologio del server.** Ogni ora il plugin confronta l'orologio del server con l'ora esatta, letta dal **sito di riferimento** (predefinito: l'**INRIM**, l'Istituto Nazionale di Ricerca Metrologica, che realizza l'ora legale italiana UTC(IT)). Se il sito di riferimento non risponde, usa il **sito di riserva**. Se l'orologio del server è sfasato, il plugin **corregge da solo** l'ora che usa.
- **Riquadro "Data e ora"** in *Albo Pretorio › Impostazioni*: mostra l'ora usata dall'Albo, l'orologio del server, l'eventuale sfasamento, l'ultima verifica con il sito usato e il pulsante **Verifica ora**. Ci sono anche i **link ai siti di riferimento e di riserva**, per un confronto a colpo d'occhio. Se il fuso di WordPress non è Roma, lo segnala. Non influisce sull'Albo, ma conviene correggerlo per il resto del sito.
- Se il server non riesce a raggiungere le fonti dell'ora esatta (ad esempio per un firewall), il plugin continua a funzionare con l'ultimo sfasamento noto o con l'orologio del server, e lo segnala nel riquadro.

### Sito di riferimento e sito di riserva per l'ora

In **Albo Pretorio › Impostazioni** ci sono due campi per scegliere da dove il plugin legge l'ora esatta:

| Campo | Predefinito | A cosa serve |
|---|---|---|
| **Sito di riferimento per l'ora** | `https://www.inrim.it/` (INRIM) | Il sito interrogato ogni ora. Se lo lasci vuoto si torna all'INRIM. |
| **Sito di riserva per l'ora** | `https://www.google.com/` | Usato **solo** se il sito di riferimento non risponde. Lascialo vuoto per non usare una riserva. |

![Campi per il sito di riferimento e il sito di riserva dell'ora](img/screenshot/14-siti-ora.png)

- Va inserito l'indirizzo di un **sito web** (`https://…`). Il plugin legge l'ora dalla risposta del sito, quindi non serve un server NTP. Se scrivi solo `www.inrim.it`, il plugin aggiunge `https://` da solo. Indirizzi non validi vengono ignorati e si torna al predefinito.
- Scegli siti **affidabili e sempre raggiungibili**, come grandi siti istituzionali o di servizi pubblici. Il consiglio è lasciare l'INRIM come riferimento.
- Quando cambi uno dei due siti, la verifica riparte la prima volta che riapri le Impostazioni. Nel riquadro *Data e ora* vedi quale sito ha risposto. Se ha risposto la riserva, compare *"sito di riserva: il sito di riferimento non ha risposto"*.

> 💡 La soluzione migliore resta far sincronizzare l'orologio del server ai server NTP dell'INRIM (`ntp1.inrim.it`, `ntp2.inrim.it`, `time.inrim.it`): chiedilo al tuo hosting o al CED. Così l'ora è giusta per tutto il sito, e il plugin resta una protezione in più.

Abbiamo provato il plugin con WordPress impostato su UTC e l'ora simulata alle **00:30 italiane del 05/02/2027**: gli atti programmati per il 05/02 sono comparsi subito, mentre WordPress da solo avrebbe considerato ancora il 04/02. Abbiamo provato anche il caso in cui il sito di riferimento non è raggiungibile: il plugin ha usato il sito di riserva, ha rilevato l'orologio del server avanti di 7 minuti e ha corretto l'ora da solo.

---

## 12. Personalizzazione per ogni ente

![Pagina delle impostazioni del plugin](img/screenshot/05-impostazioni.png)

Ogni ente adatta il plugin **al proprio sito e ai propri amministratori** dal menu **Albo Pretorio › Impostazioni**, senza modificare il codice:

| Impostazione | A cosa serve | Esempio |
|---|---|---|
| **Tabelle TablePress dell'Albo** | Quali tabelle sono dell'Albo | `7, 9` |
| **Giorni di pubblicazione ordinari** | Durata standard | `15` |
| **Durata per tipologia di atto** | Regole speciali, una per riga | `conto consuntivo = 30` |
| **Interruzioni del servizio** | Giorni da recuperare con la proroga | `14/12/2026 - 15/12/2026 = guasto` |
| **Qualifica del firmatario** | Ruolo di chi firma relata e avviso | `Il Segretario Comunale` |
| **Nome del Responsabile** | Chi firma relata e avviso | `Dott.ssa Maria Rossi` |
| **Luogo** | Città accanto alla data | `Roma` |
| **Tipo di atto nella relata** | Come viene chiamato l'atto | `Deliberazione della Giunta Comunale`, `Determinazione` |
| **Dati dell'Ente** | Indirizzo, C.F. e PEC nell'intestazione | `P.zza Municipio 1 – Roma · C.F. … · PEC …` |
| **Atti programmati** | Se spuntato, il pubblico vede gli atti programmati (senza allegato) | non spuntato *(consigliato)* |
| **Sito di riferimento per l'ora** | Da dove si legge l'ora esatta | `https://www.inrim.it/` *(predefinito)* |
| **Sito di riserva per l'ora** | Usato se il riferimento non risponde | `https://www.google.com/` *(predefinito)* |
| **Primo numero di registro** | Da quale numero parte il registro di quest'anno | `1` |
| **Atti conclusi** | Se spuntato, toglie dall'elenco pubblico gli atti conclusi. Utile se negli oggetti compaiono nomi di persone | non spuntato |
| **Operatori** | Chi inserisce gli atti e stampa le relate | *(vedi sotto)* |
| **Responsabili dell'Albo** | Chi in più annulla, sblocca e conferma le date | *(vedi sotto)* |
| **Contatore visite** | Mostra "Visite: N" sotto gli articoli | attivo / disattivo |
| **Vecchi indirizzi dell'Albo** | Reindirizza i link del vecchio Albo | `/albo-vecchio/ = /albo-pretorio/` |

**Nome e logo** dell'ente nei documenti sono quelli del sito WordPress (*Impostazioni › Generali* e logo del tema). Se il campo *Dati dell'Ente* è vuoto, il plugin usa quelli del tema **ItaliaWP3**, se presenti.

**Chi può fare cosa**

| Chi | Può |
|---|---|
| **Amministratore** | Tutto, comprese le impostazioni |
| **Responsabile dell'Albo** (scelto in Impostazioni) | Tutto ciò che fa l'operatore; in più annullare, sbloccare e confermare le date |
| **Operatore** (scelto in Impostazioni) | Inserire e programmare gli atti, correggerli il primo giorno, stampare relate e avvisi, consultare il registro |
| **Visitatore** | Consultare l'Albo e scaricare gli atti in pubblicazione |

Finché non scegli nessun operatore, può inserire gli atti chiunque possa modificare le tabelle di TablePress (di solito Editori e Autori). Quando ne scegli almeno uno, gli altri non modificano più le tabelle dell'Albo.

---

## 13. Requisiti e installazione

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

**Aggiornamento da una versione precedente:** carica il nuovo .zip allo stesso modo e conferma *"Sostituisci la versione installata"*. Impostazioni, tabelle, shortcode e contatori restano come sono.

> ⚠️ **Se aggiorni dalla 2.x:**
> 1. fai prima un **backup** del sito (file e database);
> 2. dopo l'aggiornamento apri *Albo Pretorio › Impostazioni* e controlla che in alto ci sia **"Protezione degli allegati: attiva"**;
> 3. scegli **operatori** e **responsabili** e, se serve, il **primo numero di registro**;
> 4. da una finestra anonima apri l'indirizzo diretto di un documento scaduto: deve rispondere che non è più disponibile.
>
> Gli atti già pubblicati vengono **importati** con date, annullamenti, impronte e download. Conservano il loro numero e **non** ricevono un numero di registro. Quelli già iniziati risultano bloccati.

Dopo l'installazione il plugin compare nell'elenco dei plugin, insieme a TablePress, e nel menu a sinistra appare la voce **Albo Pretorio**:

![Il plugin installato nell'elenco dei plugin di WordPress](img/screenshot/01-plugin-installato.png)

---

## 14. Altre funzioni

- **Contatore dei download** di ogni atto e **contatore delle visite** delle pagine. Non usa cookie, IP o dati personali, quindi è conforme al GDPR. Non conta i bot e gli utenti collegati, e funziona anche con la cache attiva.
- **Elenco "Date da verificare"** in Impostazioni: atti senza data di pubblicazione o con date incoerenti, con la data minima corretta suggerita.
- **Pagina dell'Albo a tutta larghezza** e stampa ottimizzata dell'elenco.
- **Aggiornamento dalla versione precedente** (*IPAB – Albo Pretorio*): impostazioni e contatori vengono copiati in automatico una sola volta. I dati vecchi non vengono cancellati.

---

## 15. Domande frequenti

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
La relata è disponibile dal primo giorno di pubblicazione, e non per gli atti con *Date da verificare*. Prima dell'inizio puoi stampare l'**avviso**. Correggi le date nella tabella e riprova.

**Vado in ferie: posso preparare gli atti prima?**
Sì: inseriscili da *Albo Pretorio › Nuovo atto* con la data di pubblicazione futura. Compariranno da soli quel giorno (vedi il [punto 3](#3-caricare-un-atto-e-programmare-la-pubblicazione)).

**L'orologio del server è sbagliato: le date saranno giuste?**
Sì. Il plugin usa sempre l'ora italiana e corregge lo sfasamento del server (vedi il [punto 11](#11-data-e-ora-italiana)). Puoi controllarlo nel riquadro *Data e ora* in Impostazioni.

**Posso usare un sito diverso dall'INRIM per l'ora?**
Sì: in *Impostazioni* cambia **Sito di riferimento per l'ora** e, se vuoi, **Sito di riserva per l'ora**. Usa siti https affidabili. Se svuoti il riferimento, si torna all'INRIM.

**Nel riquadro "Data e ora" c'è scritto che la verifica non è riuscita.**
Probabilmente il server del sito non può collegarsi a internet verso l'esterno (firewall dell'hosting). L'Albo funziona lo stesso con l'orologio del server. Chiedi all'hosting di permettere le connessioni https in uscita verso il sito di riferimento, oppure di sincronizzare il server con i server NTP dell'INRIM.

**Ho annullato un atto per errore.**
Il responsabile apre la scheda dell'atto e preme **Togli l'annullamento**, oppure svuota la cella ANNULLAMENTO e salva: l'atto torna nel suo stato normale.

**Ho corretto un atto ma, dopo il salvataggio, è tornato com'era.**
È già bloccato, perché il primo giorno di pubblicazione è passato. Chiedi al responsabile di sbloccarlo da *Albo Pretorio › Atti e relate › Scheda*.

**"Protezione degli allegati: NON attiva".**
Il server non applica le regole del file `wp-content/uploads/.htaccess`. Chiedi all'assistenza dell'hosting di abilitarle. Nel frattempo l'Albo funziona, ma chi conosce l'indirizzo diretto apre anche i documenti scaduti.

**Se disattivo il plugin cosa succede?**
I documenti già scaduti restano chiusi e i dati dell'archivio non vengono cancellati.

**Nella relata non compare l'impronta SHA-256.**
L'impronta si calcola solo per i file caricati nel sito. Per i link a siti esterni non è disponibile.

---

## 16. Schermate e novità

Le schermate vengono da un sito WordPress di prova (*Comune di Esempio*) con il plugin installato e **dati di esempio**. Il pannello è in inglese perché il sito di prova non ha la lingua italiana. Sul vostro sito in italiano le voci di WordPress e TablePress saranno tradotte, mentre le pagine del plugin sono già in italiano.

| Schermata | Dove si trova |
|---|---|
| [Plugin installato](img/screenshot/01-plugin-installato.png) | *Plugin › Plugin installati* |
| [Tabella prima del salvataggio](img/screenshot/02-tabella-prima.png) | *TablePress › Modifica tabella* |
| [Tabella dopo il salvataggio](img/screenshot/03-tabella-dopo.png) | *TablePress › Modifica tabella* |
| [Atti e relate](img/screenshot/04-relate.png) | *Albo Pretorio › Atti e relate* |
| [Impostazioni e date da verificare](img/screenshot/05-impostazioni.png) | *Albo Pretorio › Impostazioni* |
| [Relata con proroga](img/screenshot/06-relata.png) | pulsante *Relata* |
| [Albo nel sito pubblico](img/screenshot/07-sito-pubblico.png) | pagina con lo shortcode `[albo_pretorio]` |
| [Relata di un atto annullato](img/screenshot/08-relata-annullato.png) | pulsante *Relata* |
| [Avviso di pubblicazione](img/screenshot/09-avviso.png) | pulsante *Avviso* |
| [Albo corrente](img/screenshot/10-albo-corrente.png) | shortcode con `mostra="corso"` |
| [Albo storico](img/screenshot/11-albo-storico.png) | shortcode con `mostra="storico"` |
| [Nuovo atto e atti programmati](img/screenshot/12-nuovo-atto.png) | *Albo Pretorio › Nuovo atto* |
| [Atti programmati visti da chi accede al pannello](img/screenshot/13-anteprima-redattori.png) | pagina dell'Albo, da collegati |
| [Siti di riferimento per l'ora](img/screenshot/14-siti-ora.png) | *Albo Pretorio › Impostazioni* |
| [Scheda dell'atto](img/screenshot/15-scheda-atto.png) | *Albo Pretorio › Atti e relate › Scheda* |
| [Registro delle operazioni](img/screenshot/16-registro-operazioni.png) | *Albo Pretorio › Registro operazioni* |

### Novità della versione 3.1.0

- **Corretto:** gli allegati degli atti conclusi, programmati o annullati si potevano ancora aprire conoscendo l'indirizzo diretto del file. Ora sono protetti: **si consiglia l'aggiornamento a tutti**
- **Corretto:** due atti con lo stesso numero ora hanno link, impronta e relata distinti
- **Corretto:** relata e avviso si basano sui dati registrati e li aprono solo gli utenti autorizzati
- **Numero di registro** automatico, per anno
- **Blocco** dell'atto dopo il primo giorno; **sblocco** e **annullamento** riservati al responsabile, con motivo
- **Scheda dell'atto** con la sua storia, **registro delle operazioni** con verifica dell'integrità ed esportazione per Excel
- **Operatori e responsabili** scelti nelle impostazioni
- **Cambiato:** la colonna ANNULLAMENTO di un atto già bloccato la può modificare solo il responsabile
- Licenza **GPLv2 o successiva**

### Novità della versione 2.6.1

- **Sito di riferimento per l'ora** (predefinito INRIM) e **sito di riserva** impostabili da *Impostazioni*
- Nel riquadro *Data e ora*: link ai due siti per il confronto, indicazione del sito che ha risposto, verifica immediata dopo la modifica

### Novità della versione 2.6.0

- Pagina **Nuovo atto**: si carica il PDF (o il .p7m firmato) e si compilano i dati senza aprire TablePress
- **Pubblicazione programmata**: gli atti con data futura restano nascosti al pubblico e compaiono da soli il giorno di inizio. Prima, invece, erano già visibili con il "Dal…" e l'allegato
- Elenco **Atti programmati** e anteprima per chi accede al pannello
- **Data e ora sempre italiane** (Europe/Rome, ora legale compresa) e **correzione automatica dell'orologio del server** con verifica oraria sull'ora esatta (INRIM)

### Novità della versione 2.5.0

- **Proroga automatica** per interruzione del servizio di pubblicazione, indicata nella tabella e nella relata
- **Annullamento** degli atti con data e motivazione, colonna *ANNULLAMENTO* facoltativa
- **Avviso di pubblicazione** stampabile, anche prima dell'inizio della pubblicazione
- **Impronta SHA-256** del documento pubblicato nella relata e nell'avviso, con segnalazione se il file viene sostituito
- **Albo corrente e storico** con il parametro `mostra` dello shortcode

---

**Codice:** la cartella [`pa-albo-pretorio/`](pa-albo-pretorio) contiene i sorgenti del plugin, gli stessi dello zip. **Licenza:** [GPL versione 2](LICENSE) o successiva.

**Autore:** Gaetano D'Andrea · Segnalazioni e suggerimenti: apri una [Issue](https://github.com/TANO82D/pa-albo-pretorio/issues)
