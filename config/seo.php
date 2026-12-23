<?php

/*
|--------------------------------------------------------------------------
| Guide SEO, in italiano e in inglese
|--------------------------------------------------------------------------
|
| Ogni voce diventa una rotta GET /{slug} e compare in /sitemap.xml e nel footer.
| Viste: 'pages' → seo.{slug}, 'pages_en' → en.seo.{slug}. La chiave 'it' delle voci
| inglesi è lo slug della guida italiana corrispondente (hreflang e selettore lingua).
| Vedi App\Support\SeoGuides. Titolo e description devono essere unici:
| title sotto i 60 caratteri, description sotto i 160 circa.
|
*/

return [

    'pages' => [

        'inviare-file-grandi-gratis' => [
            'title' => 'Inviare file grandi gratis, fino a 30 GB senza account',
            'description' => 'Invia file pesanti fino a 30 GB gratis e senza registrazione. Il file viene cifrato nel tuo browser e si cancella da solo dopo 1-30 giorni.',
            'h1' => 'Inviare file grandi gratis, fino a 30 GB',
            'nav' => 'Inviare file grandi',
        ],

        'alternativa-wetransfer' => [
            'title' => 'Alternativa a WeTransfer gratis, cifrata e senza account',
            'description' => 'Cerchi un\'alternativa a WeTransfer? Invia file fino a 30 GB gratis, senza account, con cifratura end-to-end fatta nel browser prima del caricamento.',
            'h1' => 'Un\'alternativa a WeTransfer, con la cifratura vera',
            'nav' => 'Alternativa a WeTransfer',
        ],

        'inviare-video-pesanti-whatsapp' => [
            'title' => 'Inviare video pesanti su WhatsApp senza perdere qualità',
            'description' => 'Video troppo pesante per WhatsApp o compresso male? Caricalo qui fino a 30 GB e incolla il link nella chat: chi lo apre scarica il file originale.',
            'h1' => 'Inviare un video pesante su WhatsApp senza comprimerlo',
            'nav' => 'Video pesanti su WhatsApp',
        ],

        'file-troppo-grande-gmail' => [
            'title' => 'File troppo grande per Gmail? Invialo con un link',
            'description' => 'Gmail accetta allegati fino a 25 MB. Per file più grandi carica il file qui, fino a 30 GB, e incolla il link nell\'email. Gratis e senza account.',
            'h1' => 'File troppo grande per Gmail? Mandalo con un link',
            'nav' => 'File troppo grande per Gmail',
        ],

        'inviare-documenti-riservati' => [
            'title' => 'Inviare documenti riservati in modo sicuro e cifrato',
            'description' => 'Contratti, buste paga, documenti d\'identità: inviali cifrati nel browser, con password, limite di download e cancellazione automatica.',
            'h1' => 'Inviare documenti riservati in modo sicuro',
            'nav' => 'Documenti riservati',
        ],

        'inviare-documenti-avvocato' => [
            'title' => 'Inviare documenti all\'avvocato online, cifrati',
            'description' => 'Contratti, atti e prove da mandare al tuo avvocato: inviali cifrati nel browser, senza account né email, con password e cancellazione automatica.',
            'h1' => 'Inviare documenti all\'avvocato in modo riservato',
            'nav' => 'Documenti all\'avvocato',
        ],

        'inviare-referti-medici' => [
            'title' => 'Inviare referti medici online in modo riservato',
            'description' => 'Referti, esami e immagini da mandare al medico: cifrali nel browser e condividi un link che scade dopo 1-30 giorni. Gratis e senza account.',
            'h1' => 'Inviare referti medici in modo riservato',
            'nav' => 'Referti medici',
        ],

        'inviare-documenti-commercialista' => [
            'title' => 'Inviare documenti al commercialista, cifrati e gratis',
            'description' => 'CU, spese mediche, fatture e documenti d\'identità: mandali al commercialista in un solo link cifrato, oppure fatti mandare un link per caricarli.',
            'h1' => 'Inviare documenti al commercialista senza allegati',
            'nav' => 'Documenti al commercialista',
        ],

        'alternativa-swisstransfer' => [
            'title' => 'SwissTransfer o FlashSend? Confronto sincero',
            'description' => 'SwissTransfer arriva a 50 GB. FlashSend cifra end-to-end e non chiede l\'email. Le differenze, e quando conviene l\'uno o l\'altro.',
            'h1' => 'SwissTransfer o FlashSend: quale scegliere',
            'nav' => 'Confronto con SwissTransfer',
        ],

        'crittografia-end-to-end' => [
            'title' => 'Come funziona la crittografia end-to-end dei tuoi file',
            'description' => 'Cosa succede al tuo file dal momento in cui lo scegli: cifratura AES-256-GCM nel browser, chiave solo nel link, server che vede soltanto dati illeggibili.',
            'h1' => 'Come funziona la crittografia end-to-end',
            'nav' => 'Come funziona la crittografia',
        ],

    ],

    'pages_en' => [

        'send-large-files-free' => [
            'it' => 'inviare-file-grandi-gratis',
            'title' => 'Send large files free, up to 30 GB with no account',
            'description' => 'Send files up to 30 GB for free, with no sign-up and no email address. Files are encrypted in your browser and deleted after 1 to 30 days.',
            'h1' => 'Send large files for free, up to 30 GB',
            'nav' => 'Send large files',
        ],

        'wetransfer-alternative' => [
            'it' => 'alternativa-wetransfer',
            'title' => 'A free, encrypted WeTransfer alternative with no account',
            'description' => 'Looking for a WeTransfer alternative? Send up to 30 GB for free, without an account or email, with end-to-end encryption done in your browser.',
            'h1' => 'A WeTransfer alternative that can\'t read your files',
            'nav' => 'WeTransfer alternative',
        ],

        'send-large-videos-whatsapp' => [
            'it' => 'inviare-video-pesanti-whatsapp',
            'title' => 'How to send large videos on WhatsApp in full quality',
            'description' => 'Video too big for WhatsApp, or blurry once it arrives? Upload it here, up to 30 GB, and paste the link in the chat. They get the original file.',
            'h1' => 'Send a large video on WhatsApp without losing quality',
            'nav' => 'Large videos on WhatsApp',
        ],

        'gmail-attachment-too-large' => [
            'it' => 'file-troppo-grande-gmail',
            'title' => 'Gmail attachment too large? Send a link instead',
            'description' => 'Gmail attachments stop at 25 MB. For anything bigger, upload the file here, up to 30 GB, and paste the link in your email. Free, no account.',
            'h1' => 'Attachment too large for Gmail? Send a link',
            'nav' => 'Gmail attachment too large',
        ],

        'send-confidential-documents' => [
            'it' => 'inviare-documenti-riservati',
            'title' => 'How to send confidential documents securely online',
            'description' => 'Send contracts, payslips and ID copies encrypted in your browser, with a password, a download limit and automatic deletion. Free, no account.',
            'h1' => 'How to send confidential documents securely',
            'nav' => 'Confidential documents',
        ],

        'send-documents-to-lawyer' => [
            'it' => 'inviare-documenti-avvocato',
            'title' => 'How to send documents to your lawyer, encrypted',
            'description' => 'Contracts, evidence, recordings: send them to your lawyer in one encrypted link, with a password and automatic deletion. No account or email needed.',
            'h1' => 'How to send documents to your lawyer privately',
            'nav' => 'Documents for your lawyer',
        ],

        'send-medical-records' => [
            'it' => 'inviare-referti-medici',
            'title' => 'How to send medical records and scans privately',
            'description' => 'Send test results, X-rays and MRI scans to a doctor with an encrypted link that expires after 1 to 30 days. Free, no account, no email address.',
            'h1' => 'How to send medical records privately',
            'nav' => 'Medical records',
        ],

        'send-documents-to-accountant' => [
            'it' => 'inviare-documenti-commercialista',
            'title' => 'How to send tax documents to your accountant securely',
            'description' => 'Send tax forms, receipts and ID to your accountant in one encrypted link, or get a link from them to upload everything. Free and without an account.',
            'h1' => 'How to send tax documents to your accountant',
            'nav' => 'Documents for your accountant',
        ],

        'swisstransfer-alternative' => [
            'it' => 'alternativa-swisstransfer',
            'title' => 'SwissTransfer or FlashSend? An honest comparison',
            'description' => 'SwissTransfer takes files up to 50 GB. FlashSend is end-to-end encrypted and doesn\'t ask for your email. How they differ and when to use each.',
            'h1' => 'SwissTransfer or FlashSend: which one to use',
            'nav' => 'SwissTransfer comparison',
        ],

        'end-to-end-encryption-explained' => [
            'it' => 'crittografia-end-to-end',
            'title' => 'How end-to-end encryption protects the files you send',
            'description' => 'What happens to your file step by step: AES-256-GCM encryption in the browser, the key only in the link, and a server that sees nothing but scrambled data.',
            'h1' => 'How end-to-end encryption works on your files',
            'nav' => 'How the encryption works',
        ],

    ],

];
