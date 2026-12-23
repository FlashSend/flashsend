<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['What is the WhatsApp file size limit?', 'Files sent as a document can be up to 2 GB. Videos sent the normal way, from the gallery, are compressed and lose quality.'],
    ['Does the video lose quality with a link?', 'No. Whoever opens the link downloads exactly the file you uploaded, with the same resolution and size.'],
    ['Can I do this from my phone?', 'Yes. Open the site in your phone browser, choose the video from your gallery and share the link in the chat.'],
    ['Does the recipient need an app?', 'No, a browser is enough. For videos of many GB, a computer with Chrome or Edge is more convenient.'],
    ['How long is the video available?', '1 to 30 days, your choice, then it is deleted. Tell people to download it in time. Files disabled after an abuse report are an exception: we may keep the encrypted copy.'],
]">
    <x-slot:lead>WhatsApp compresses videos and turns away files that are too big. With a link, the video arrives untouched, even if it weighs tens of gigabytes.</x-slot:lead>

    <h2>Why videos look worse on WhatsApp</h2>
    <p>When you send a video from your gallery, WhatsApp <strong>compresses</strong> it to save data. Fine detail smears and text on screen gets hard to read. Sending it as a document keeps the quality, but there is a ceiling of <strong>2 GB per file</strong>, and a long 4K clip can easily go past it.</p>

    <h2>The fix: upload the video and paste the link</h2>
    <ol>
        <li>Open the <a href="{{ route('home') }}">upload page</a> on your phone or computer.</li>
        <li>Choose the video, up to 30 GB. Nothing is compressed.</li>
        <li>Pick an expiry of 1 to 30 days and add a password if you want one.</li>
        <li>Copy the link and paste it in the chat. Groups work too.</li>
    </ol>
    <p>Whoever taps the link sees the file name, the size and a download button. The video is decrypted on their own device.</p>

    <h2>If the video is under 2 GB</h2>
    <p>You may not need us at all. In WhatsApp tap the attachment icon, choose <strong>Document</strong> and pick the video file: it goes through without being compressed. A link is handier when the file is bigger than that, when you want it to expire, or when some people aren't on WhatsApp.</p>

    <h2>What about privacy?</h2>
    <p>The video is encrypted in your browser before the upload, and the key is only in the link. Anyone without the full link, us included, sees unreadable data. In a big group, remember that every member can open it: add a <strong>password</strong> and share it separately, or set a <strong>download limit</strong>.</p>

    <h2>Practical tips</h2>
    <ul>
        <li><strong>Several videos?</strong> Select them all together: they go in one link.</li>
        <li><strong>On a phone</strong>, keep the screen on and the page open until the upload finishes. If the network drops, it carries on from where it stopped.</li>
        <li><strong>Use Wi-Fi</strong> for long videos, both to upload and to download.</li>
    </ul>
</x-seo-page>
