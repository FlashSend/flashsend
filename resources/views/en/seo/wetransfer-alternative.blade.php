<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['Is it really free?', 'Yes. There is no paid plan, no account and no advertising. The limits are 30 GB per transfer and 30 GB per day from the same connection; the whole service accepts up to '.\App\Services\TrafficCap::label().'.'],
    ['Can I send several files at once, as on WeTransfer?', 'Yes. Pick several files or whole folders: they go in a single link, and the recipient downloads them one by one or all together as a .zip created in their browser.'],
    ['Does the recipient get an email?', 'No. We do not ask for email addresses: you get a link and send it yourself, wherever you prefer.'],
    ['What does encryption in the browser mean?', 'The file is encrypted on your device before it is uploaded, and the key stays only in the link. The server stores data it cannot read.'],
    ['How long does the file stay online?', '1 to 30 days, your choice. Then it is deleted automatically. Files disabled after an abuse report are an exception: we may keep the encrypted copy.'],
]">
    <x-slot:lead>If you need to send a big file without signing up, and without the service being able to read it, here is how this alternative works and where it differs.</x-slot:lead>

    <h2>Why people look for a WeTransfer alternative</h2>
    <p>WeTransfer is still easy to use, but its free plan has become tight. As of December 2026 <a href="https://wetransfer.com/help-center/subscriptions/plan-limits" target="_blank" rel="noopener noreferrer">its help center</a> lists up to 10 transfers or 3 GB in total in any 30 days. Limits change, so check their page. People usually want one of two things: <strong>to send bigger files without paying</strong>, or <strong>to know who can read what they send</strong>.</p>

    <h2>What you get here</h2>
    <table>
        <thead><tr><th></th><th>{{ config('filedrop.brand') }}</th></tr></thead>
        <tbody>
            <tr><td>Maximum size per transfer</td><td>30 GB, free</td></tr>
            <tr><td>Account</td><td>Not needed, to send or to receive</td></tr>
            <tr><td>Email address</td><td>Not asked for: you share the link yourself</td></tr>
            <tr><td>Encryption</td><td>End-to-end, done in the browser before the upload</td></tr>
            <tr><td>Who can read the file</td><td>Only people with the full link</td></tr>
            <tr><td>Expiry</td><td>1 to 30 days, your choice</td></tr>
            <tr><td>Password and download limit</td><td>Yes, optional</td></tr>
            <tr><td>Several files in one transfer</td><td>Yes, whole folders too</td></tr>
            <tr><td>In-browser preview</td><td>Photos, PDFs, video and audio up to 100 MB</td></tr>
            <tr><td>Download receipt</td><td>Yes: see whether and when the file was downloaded</td></tr>
        </tbody>
    </table>

    <h2>The difference that matters: who holds the key</h2>
    <p>Most transfer services encrypt files on the way and on their disks. WeTransfer <a href="https://wetransfer.com/help-center/security-privacy/how-do-we-protect-your-files" target="_blank" rel="noopener noreferrer">says it does both</a>. That protects you from someone tapping the connection or stealing a drive. But when a service encrypts files on its own servers, it is the service that manages the keys, and you have to trust it with the contents.</p>
    <p>Here the file is encrypted in your browser with AES-256-GCM, and the key travels only inside the link, after the <code>#</code>. That part of the address is never sent to the server. We store encrypted data and have no way to open it, file names included.</p>
    <p>There is a price, and it's fair to say so: <strong>if you lose the link, the file can't be recovered</strong>, because nobody else has the key.</p>

    <h2>When WeTransfer is the better choice</h2>
    <ul>
        <li>You need to send more than 30 GB at once and are happy to pay for a plan.</li>
        <li>You want the service to email the recipient for you.</li>
        <li>The file has to stay online for more than 30 days, which takes a paid plan.</li>
    </ul>
    <p>For everything else, especially large or private files, <a href="{{ route('home') }}">try sending one now</a>.</p>
</x-seo-page>
