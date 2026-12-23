<x-seo-page :page="$page" :slug="$slug" :related="$related" :request="true" :faqs="[
    ['Does my lawyer need to sign up or install anything?', 'No. They open the link in a browser and download the documents. No account, email address or software is needed.'],
    ['Can you read the documents?', 'No. They are encrypted in your browser and the key is only in the link, in a part browsers do not send to the server. We see unreadable data, its size and the dates.'],
    ['Can I tell whether they were downloaded?', 'Yes. The download receipt shows whether and when the file was downloaded. It does not say who did it, and it is not legal proof of delivery or service.'],
    ['Does using it protect attorney-client privilege?', 'We cannot promise that. Privilege depends on the law where you are and on how you and your lawyer communicate. Encryption helps keep the contents private; for the legal side, ask your lawyer.'],
    ['Is it anonymous?', 'No. We do not ask for your name or email, but your IP address stays in the security log, normally for 30 days.'],
]">
    <x-slot:lead>Contracts, exported chats, photos, recordings: the files are often large, and almost always meant for one reader. Here is how to send them with an encrypted link.</x-slot:lead>

    <h2>First, ask how your lawyer wants them</h2>
    <p>Many firms have a client portal. If yours does, use it: everything ends up in your case file. If the answer is "just email them to me", a link is a better way to do that.</p>

    <h2>Why not a plain attachment</h2>
    <p>Attachments stay in your sent mail, in the firm's inbox and in the backups of both, often for years. Large recordings and scans may not go through at all. With an encrypted link, all that remains in the email is an address that leads nowhere once the expiry you chose has passed.</p>

    <h2>How to send the documents</h2>
    <ol>
        <li><strong>Put everything in one folder</strong> with clear names, such as <code>01 contract</code> and <code>02 termination letter</code>. The recipient sees the same structure.</li>
        <li><strong>Drag the folder</strong> onto the <a href="{{ route('home') }}">upload page</a>. You can send up to 30 GB.</li>
        <li><strong>Turn on the password</strong> and pick the expiry. Seven days gives a busy office time to download.</li>
        <li><strong>Email the link</strong> and give the password over the phone or by text.</li>
        <li><strong>Check the receipt.</strong> Once the files have been downloaded you can delete them straight away instead of waiting.</li>
    </ol>

    <h2>If you are the lawyer</h2>
    <p>You can turn it around: <a href="{{ route('requests.create.en') }}">create a request</a>, write what you need and send the link to your client. They upload without signing up, and only your private inbox can open the files. Three things to know:</p>
    <ul>
        <li>the link accepts files for {{ implode(', ', array_slice(config('filedrop.request_expiry_days'), 0, -1)) }} or {{ last(config('filedrop.request_expiry_days')) }} days, as you choose;</li>
        <li>each delivery is deleted {{ (int) config('filedrop.default_expiry_days') }} days after it was uploaded, so download it in time;</li>
        <li>save the link to your inbox: it holds your key, and if you lose it nobody can recover the files.</li>
    </ul>
    <p>Check your professional rules on handling client data before using any online tool, this one included.</p>

    <h2>Always keep the originals</h2>
    <p>{{ config('filedrop.brand') }} is for delivery, not storage. Keep the original files, unedited, especially if they may be used as evidence. The online copy disappears and can't be recovered.</p>
    <p>For the technical side, read <a href="{{ route('seo.en.end-to-end-encryption-explained') }}">how end-to-end encryption works on your files</a>.</p>
</x-seo-page>
