<x-seo-page :page="$page" :slug="$slug" :related="$related" :request="true" :faqs="[
    ['Can I put everything in one link?', 'Yes. Choose several files or a whole folder, up to 30 GB. Your accountant downloads them one by one or all together as a .zip.'],
    ['Does my accountant need an account?', 'No, neither to receive your files nor to create a request for you.'],
    ['How long do they have to download them?', '1 to 30 days, your choice. For work, 7 days is almost always enough, even with a weekend in between.'],
    ['Can you read the documents?', 'No. They are encrypted in the browser and the key never reaches our servers.'],
    ['Is the firm notified when a client uploads files?', 'No, because we do not ask for email addresses. The firm opens its inbox link to see what has arrived, so it helps if the client sends a quick message.'],
]">
    <x-slot:lead>Tax forms, bank statements, receipts, a copy of your ID: together they say almost everything about you. Here is how to send them without ten emails full of attachments.</x-slot:lead>

    <h2>One link instead of ten attachments</h2>
    <p>By email, documents arrive in pieces with names like <code>scan_0042.pdf</code>, and stay in both mailboxes for years. With a link you send one tidy, encrypted folder that deletes itself after the handover. If your accountant already has a secure portal, use that instead: it keeps everything in one place.</p>

    <h2>If you're the client</h2>
    <ol>
        <li><strong>Make a folder</strong> and give the files names that make sense: <code>income</code>, <code>bank interest</code>, <code>donations</code>. Add the forms you received, such as a W-2 and 1099s in the US or a P60 in the UK.</li>
        <li><strong>Drag it</strong> onto the <a href="{{ route('home') }}">upload page</a> and choose an expiry, for example 7 days.</li>
        <li><strong>Turn on the password</strong>, above all if there's an ID, a Social Security number or bank details inside.</li>
        <li><strong>Send the link</strong> to your accountant and the password some other way.</li>
        <li><strong>Check the receipt</strong> to see whether it was downloaded.</li>
    </ol>
    <p>Be wary of messages that claim to come from your accountant and ask for documents out of the blue. If in doubt, call them on the number you already have.</p>

    <h2>If you're the accountant</h2>
    <p>You can spare yourself photos sent over chat: <a href="{{ route('requests.create.en') }}">create a file request</a>, list what you need and send the link to your client. They drop in the documents without signing up.</p>
    <ul>
        <li>Create <strong>one request per client</strong>, so documents don't get mixed up.</li>
        <li>The link accepts files for {{ implode(', ', array_slice(config('filedrop.request_expiry_days'), 0, -1)) }} or {{ last(config('filedrop.request_expiry_days')) }} days, up to {{ (int) config('filedrop.request_max_uploads') }} deliveries.</li>
        <li>Each delivery stays available for {{ (int) config('filedrop.default_expiry_days') }} days: download it to your own records as soon as it arrives.</li>
        <li>Save the link to your private inbox. It holds the key: if you lose it, the files can't be opened.</li>
    </ul>

    <h2>Email, cloud or encrypted link</h2>
    <table>
        <thead><tr><th></th><th>Good for</th><th>Keep in mind</th></tr></thead>
        <tbody>
            <tr><td>Email attachment</td><td>One small document, nothing sensitive</td><td>Stays in both mailboxes until someone deletes it</td></tr>
            <tr><td>Cloud folder</td><td>Sharing back and forth all year</td><td>You have to manage access and clean up</td></tr>
            <tr><td>{{ config('filedrop.brand') }}</td><td>A single private handover</td><td>Not an archive: after 30 days at most the file is gone</td></tr>
        </tbody>
    </table>

    <h2>What a link doesn't do</h2>
    <p>It doesn't replace the firm's own duties on keeping and protecting client data. And anyone with the full link can open the files, which is why a password is a good habit. More advice in <a href="{{ route('seo.en.send-confidential-documents') }}">how to send confidential documents</a>.</p>
</x-seo-page>
