<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['What is the Gmail attachment size limit?', '25 MB for personal accounts. Above that, Gmail adds a Google Drive link instead of attaching the file. On work and school accounts the administrator sets the limit.'],
    ['Why not just use Google Drive?', 'You can. The file then takes up space in your Drive until you delete it, and you have to manage who can open it. Here it is encrypted in the browser and deletes itself after 1 to 30 days.'],
    ['Does this work with Outlook, Yahoo or other email?', 'Yes. The link is a normal web address, so you can paste it into any email, chat or document.'],
    ['Can people see the file name in the link?', 'No. The link contains only a code and the decryption key. The file name is encrypted and appears only to someone who opens the link.'],
    ['Can I protect the file with a password?', 'Yes. Turn on the password before uploading and tell the recipient some other way, for example by phone.'],
]">
    <x-slot:lead>Gmail stops at 25 MB per email. For anything bigger, up to 30 GB, upload the file here and put just the link in your message.</x-slot:lead>

    <h2>Why Gmail won't attach your file</h2>
    <p>Personal Gmail accounts can attach up to <strong>25 MB</strong> per message, all attachments combined. A high-resolution scan, a slide deck with video or a handful of photos is enough to go over. When that happens, <a href="https://support.google.com/mail/answer/6584" target="_blank" rel="noopener noreferrer">Gmail puts the file on Google Drive</a> and adds a link instead.</p>
    <p>There's a second catch: even if your own provider lets a large email out, the recipient's may refuse it.</p>

    <h2>How to send the file as a link</h2>
    <ol>
        <li>Go to the <a href="{{ route('home') }}">upload page</a> and choose the file, or several files and folders, up to 30 GB in total.</li>
        <li>Decide how long it should stay available: 1 to 30 days.</li>
        <li>Copy the link you get.</li>
        <li>Paste it into your email like any other web address.</li>
    </ol>
    <p>The recipient clicks, sees the name and size of the file and downloads it. They don't have to sign up anywhere.</p>

    <h2>Link or Google Drive: what changes</h2>
    <table>
        <thead><tr><th></th><th>{{ config('filedrop.brand') }} link</th><th>Google Drive</th></tr></thead>
        <tbody>
            <tr><td>Account</td><td>Not needed</td><td>You need a Google account</td></tr>
            <tr><td>Storage used</td><td>None, the file expires by itself</td><td>Counts towards your Drive storage</td></tr>
            <tr><td>Who can read the file</td><td>Only people with the link (encrypted in the browser)</td><td>People you allow, and the service</td></tr>
            <tr><td>How long it lasts</td><td>1 to 30 days</td><td>Until you delete it</td></tr>
        </tbody>
    </table>
    <p>If the file has to stay shared for a long time, or several people need to edit it, Drive is the right tool. If you only need to hand it over, a link that expires is simpler and leaves less behind.</p>

    <h2>A tip for work emails</h2>
    <p>If the file is confidential, turn on the <strong>password</strong> and send it by another route, such as a text message. Then even an email forwarded by mistake doesn't give the file away. There is more advice in <a href="{{ route('seo.en.send-confidential-documents') }}">how to send confidential documents</a>.</p>
</x-seo-page>
