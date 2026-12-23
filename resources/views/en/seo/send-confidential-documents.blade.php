<x-seo-page :page="$page" :slug="$slug" :related="$related" :request="true" :faqs="[
    ['Can you read my documents?', 'No. The file is encrypted in your browser and the key stays in the link, which is never sent to us in full. Our server holds only encrypted data, file name included.'],
    ['What if someone else gets hold of the link?', 'Anyone with the full link can download the file. That is why it helps to add a password, sent another way, and a download limit.'],
    ['When is the file deleted?', 'When it expires, after 1 to 30 days. If you set a maximum number of downloads, the link stops working once it is reached and the file is deleted shortly after. Files disabled after an abuse report are an exception: we may keep the encrypted copy.'],
    ['Can I use it for work?', 'It suits one-off deliveries such as contracts or accounts. It is not an archive, because files do not stay online. If your company has rules on which tools to use, follow those.'],
    ['Which encryption do you use?', 'AES-256-GCM, through the cryptography built into the browser (Web Crypto). The file is split into 50 MB blocks, each encrypted and authenticated.'],
]">
    <x-slot:lead>A contract, a payslip, a copy of your passport: files you wouldn't want sitting around in inboxes and chats. Here is how to send them with less risk.</x-slot:lead>

    <h2>The trouble with attachments</h2>
    <p>An email attachment stays in the sender's mailbox, in the recipient's, and often in backups, sometimes for years. If either account is broken into, the document is right there. Many chats have the same problem.</p>

    <h2>Three protections you can combine</h2>
    <h3>1. End-to-end encryption</h3>
    <p>The document is encrypted in your browser before it leaves. The key is only in the link you share, after the <code>#</code>, a part of the address browsers don't send to the server. We store a file we can't open.</p>
    <h3>2. A password</h3>
    <p>Add a password and give it to the recipient separately from the link, by phone or text message. Someone who stumbles on the link can't download the file. The password needs at least 8 characters, with letters and numbers, and after too many wrong attempts the download locks for longer and longer.</p>
    <h3>3. Expiry and a download limit</h3>
    <p>Set the expiry to 1 day and the limit to 1 download. Once the recipient has downloaded it, nobody else can.</p>

    <h2>Step by step</h2>
    <ol>
        <li>Open the <a href="{{ route('home') }}">upload page</a> and choose the document. Several files can go in one link.</li>
        <li>Set the expiry to <strong>1 day</strong>, downloads to <strong>1</strong> and turn on the <strong>password</strong>.</li>
        <li>Upload the file and copy the link.</li>
        <li>Send the link by email or chat, and the password some other way.</li>
    </ol>

    <h2>Before you send a copy of your ID</h2>
    <p>Make sure the request is genuine: scammers ask for ID too. Contact the company through a number or address you already know, not the one in the message. Ask whether they need the whole document or can accept some details covered up.</p>

    <h2>What no service can do</h2>
    <p>Once the recipient has downloaded the document, that copy is in their hands. And if you lose the link, the file can't be recovered, because the key isn't stored anywhere else. Those are the honest limits of a system where only the two of you hold the key.</p>
    <p>To see exactly what happens to the file, read <a href="{{ route('seo.en.end-to-end-encryption-explained') }}">how end-to-end encryption works on your files</a>.</p>
</x-seo-page>
