<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['What is the biggest file I can send?', '30 GB per transfer. That can be one file, several files or whole folders: they all go in the same link.'],
    ['Do I need an account?', 'No. Neither you nor the person receiving the file has to sign up or leave an email address.'],
    ['How long does the file stay available?', 'You choose: 1, 3, 7, 15 or 30 days (only 1 or 3 when the site is almost out of space). After that it is deleted automatically. Files disabled after an abuse report are an exception: we may keep the encrypted copy.'],
    ['Is there a daily limit?', 'Yes. You can upload up to 30 GB per day from the same connection, and the whole service accepts at most '.\App\Services\TrafficCap::label().'. '.(\App\Services\TrafficCap::monthly() ? 'The first limit resets at midnight Italian time, the second at the start of the month.' : 'Both reset at midnight, Italian time.')],
    ['Does the other person need to install anything?', 'No. They open the link in a browser and download the file. For anything over a few GB, Chrome or Edge on a computer works best, because they save straight to disk.'],
]">
    <x-slot:lead>Wedding footage, a project export, a folder of RAW photos: upload it, copy the link and send it to anyone. No account and no subscription.</x-slot:lead>

    <h2>How to send a large file in three steps</h2>
    <ol>
        <li><strong>Choose your files</strong> on the <a href="{{ route('home') }}">upload page</a>. Drag them in or browse. Folders are fine too, up to 30 GB in total.</li>
        <li><strong>Set the options</strong>: expiry after 1 to 30 days, a maximum number of downloads and, if you like, a password.</li>
        <li><strong>Copy the link</strong> and paste it wherever you're already talking: email, WhatsApp, Slack, Teams. There is also a QR code to scan with a phone.</li>
    </ol>

    <h2>Why it's free and needs no sign-up</h2>
    <p>The service does one job: moving a file from one person to another. There is no permanent storage, no shared folders and no profile to manage, so there is nothing an account would be useful for. The file stays online for as long as you chose, then it's deleted.</p>

    <h2>Your file is encrypted before it leaves</h2>
    <p>Before the upload, your browser encrypts the file with <strong>AES-256-GCM</strong>. The key ends up only in the link you share, after the <code>#</code>, a part of the address that browsers never send to a server. What reaches us is unreadable data, and the file name is encrypted too.</p>
    <p>For the full story, read <a href="{{ route('seo.en.end-to-end-encryption-explained') }}">how end-to-end encryption works on your files</a>.</p>

    <h2>What you get and what you don't</h2>
    <table>
        <thead><tr><th>Feature</th><th>Available</th></tr></thead>
        <tbody>
            <tr><td>Files up to 30 GB</td><td>Yes</td></tr>
            <tr><td>No account for sender or recipient</td><td>Yes</td></tr>
            <tr><td>End-to-end encryption in the browser</td><td>Yes</td></tr>
            <tr><td>Pause and resume uploads and downloads</td><td>Yes</td></tr>
            <tr><td>Password and download limit</td><td>Yes, optional</td></tr>
            <tr><td>Expiry</td><td>1, 3, 7, 15 or 30 days</td></tr>
            <tr><td>Several files and folders in one link</td><td>Yes</td></tr>
            <tr><td>In-browser preview of photos, PDFs, video and audio</td><td>Yes, up to 100 MB</td></tr>
            <tr><td>Download receipt (whether and when it was downloaded)</td><td>Yes</td></tr>
            <tr><td>Ads</td><td>None</td></tr>
            <tr><td>Permanent storage</td><td>No: this is for transfers, it isn't a cloud drive</td></tr>
        </tbody>
    </table>

    <h2>Tips for very large files</h2>
    <ul>
        <li><strong>Use a stable connection.</strong> The file travels in 50 MB blocks, so if the network drops the upload picks up where it left off. You can also pause it. If you close the page, you can resume from the same browser within {{ (int) config('filedrop.pending_ttl_hours') }} hours of starting by choosing the same file again.</li>
        <li><strong>Drag in whole folders.</strong> The structure is kept, and the recipient can download everything as one .zip built in their browser.</li>
        <li><strong>Warn the recipient</strong> that multi-gigabyte files are best downloaded on a computer with Chrome or Edge. Downloads can be paused and resumed, but the page has to stay open.</li>
    </ul>
</x-seo-page>
