<x-seo-page :page="$page" :slug="$slug" :related="$related" :request="true" :faqs="[
    ['Can you see my records?', 'No. They are encrypted in your browser before they leave, and the key is only in the link. We see neither the contents nor the file names.'],
    ['Can I send X-rays, CT and MRI scans?', 'Yes. If they came on a CD or DVD, copy the whole disc to a folder and drag it in, up to 30 GB. The doctor downloads it as it is and opens it with their own viewer: the in-browser preview only works for photos, PDFs, video and audio.'],
    ['How long do they stay online?', '1 to 30 days, your choice, then they are deleted automatically. Files disabled after an abuse report are an exception: we may keep the encrypted copy. With the receipt you can also delete them earlier.'],
    ['Is it HIPAA compliant? Can a clinic use it for patients?', 'We make no such claim. Healthcare providers have specific duties under laws such as HIPAA or the GDPR, and encryption alone does not meet them. This guide is for people sending their own records.'],
    ['Is it anonymous?', 'No. We do not ask for your name or email, but your IP address stays in the security log, normally for 30 days.'],
]">
    <x-slot:lead>A second opinion, a specialist in another city, a relative helping you out: sometimes you have to send your own records. Here is how to do it without leaving them in inboxes and chats.</x-slot:lead>

    <h2>First, check whether you need to send anything</h2>
    <p>Ask if the clinic has a patient portal, or if your current doctor can send the records directly. That is often the best route. If you've been asked to deliver the files yourself, read on.</p>

    <h2>What happens to records sent by email or chat</h2>
    <p>They stay in the conversation, in the phone's gallery, in the sent folder and in backups, on both sides. Even if the chat is encrypted, the scan is still there years later. A link that expires means the copy used for the handover doesn't linger.</p>

    <h2>How to send your records</h2>
    <ol>
        <li>Open the <a href="{{ route('home') }}">upload page</a> and choose the files. Several results can go in one link.</li>
        <li>Pick the expiry: 1 day if the doctor will download them right away, 3 or 7 days if you're not sure. With data this sensitive, don't keep it online longer than needed.</li>
        <li>Turn on the <strong>password</strong>. For health data it's always worth it.</li>
        <li>Send the link to the doctor and give the password another way, for example over the phone.</li>
        <li>Check the download receipt to see whether the file was downloaded.</li>
    </ol>

    <h2>X-rays, CT and MRI scans</h2>
    <p>Imaging usually comes on a disc with many folders and is far too big for email. Copy everything on the disc into a folder and drag that in. {{ config('filedrop.brand') }} keeps the structure, which the doctor's viewer needs to open the images. A photo of the screen loses detail and may not be good enough.</p>

    <h2>Send only what's needed</h2>
    <ul>
        <li>Send the results you were asked for, not your entire history.</li>
        <li>Double-check the number or address you're sending the link to.</li>
        <li>If the records belong to someone else, ask their permission first.</li>
        <li>Keep the originals: the online copy disappears and can't be recovered.</li>
    </ul>

    <h2>The limits, plainly</h2>
    <p>We can't open the files, but anyone with the full link can, unless there's a password. After the download, the copy sits on the recipient's device. And a link is no use in an emergency: if it's urgent, call.</p>
    <p>To learn more, see <a href="{{ route('security') }}">what our server sees and what it doesn't</a>.</p>
</x-seo-page>
