{{-- SwissTransfer data checked in December 2026 on the pages linked at the bottom: check again before changing it. --}}
<x-seo-page :page="$page" :slug="$slug" :related="$related" :faqs="[
    ['Is SwissTransfer safe?', 'It encrypts files in transit and on its servers in Switzerland, and says it does not analyse their contents. It also says this is not end-to-end encryption. The difference is that there you trust the service, while here the key stays in the link.'],
    ['Does SwissTransfer require an account?', 'No. To send, though, it asks for your email address and verifies it with a code, once per device.'],
    ['Is FlashSend anonymous?', 'No. We do not ask for a name, email or account, but your IP address stays in the security log, normally for 30 days.'],
    ['Which one takes bigger files?', 'SwissTransfer: 50 GB per transfer, against 30 GB on FlashSend.'],
    ['If I lose the link, can I get the file back?', 'Not with FlashSend: the key is only in the link and nobody can rebuild it. That is the price of end-to-end encryption.'],
]">
    <x-slot:lead>In short: for everyday files SwissTransfer is an excellent choice, often the better one. If nobody else should be able to read the contents, not even the service, use {{ config('filedrop.brand') }}.</x-slot:lead>

    <h2>The differences</h2>
    <table>
        <thead><tr><th></th><th>{{ config('filedrop.brand') }}</th><th>SwissTransfer free</th></tr></thead>
        <tbody>
            <tr><td>End-to-end encryption</td><td><strong>Yes</strong></td><td>No: in transit and on the servers</td></tr>
            <tr><td>Sender's email</td><td><strong>Not required</strong></td><td>Required, with a verification code</td></tr>
            <tr><td>Account</td><td>Not needed</td><td>Not needed</td></tr>
            <tr><td>Size per transfer</td><td>30 GB</td><td><strong>50 GB</strong></td></tr>
            <tr><td>Availability</td><td>1 to 30 days</td><td>1 to 30 days</td></tr>
            <tr><td>Password</td><td>Optional</td><td>Optional</td></tr>
            <tr><td>Download limit</td><td>Optional, from 1 to 50</td><td>From 1 to 250</td></tr>
            <tr><td>Email to the recipient</td><td>No, you send the link</td><td><strong>Yes, if you want</strong></td></tr>
            <tr><td>Phone app</td><td>No, it runs in the browser</td><td><strong>iOS and Android</strong></td></tr>
            <tr><td>Who runs it</td><td>A small, recent project</td><td><strong>Infomaniak, an established Swiss company</strong></td></tr>
        </tbody>
    </table>

    <h2>When to choose SwissTransfer</h2>
    <ul>
        <li>The file is over 30 GB.</li>
        <li>You want the service to email the recipient.</li>
        <li>You prefer a well-known company with its own servers in Switzerland, and the contents aren't sensitive.</li>
    </ul>

    <h2>When to choose {{ config('filedrop.brand') }}</h2>
    <ul>
        <li><strong>The contents are confidential</strong>: contracts, medical records, ID, unpublished work. The file is encrypted in your browser and we can't open it.</li>
        <li><strong>You don't want to give your email</strong>: pass the anti-bot check, upload and copy the link.</li>
        <li><strong>You need to receive documents</strong>: <a href="{{ route('requests.create.en') }}">create a link</a>, the other person uploads encrypted files, and only you can open them.</li>
    </ul>

    <h2>What end-to-end encryption changes</h2>
    <p>When a service encrypts files "in transit and at rest", it protects them from someone tapping the connection or stealing a disk. The service still manages the keys. That doesn't mean it reads your files: SwissTransfer says it doesn't. It means you have to trust it.</p>
    <p>With end-to-end encryption the key is created in your browser and stays in the link, after the <code>#</code>. Only unreadable data reaches the server. Some trust is still needed, because we are the ones who send you the page's code. The <a href="{{ route('security') }}">Security</a> page explains how to check it and what the limits are.</p>

    <h2>Where this information comes from</h2>
    <p>We checked it in December 2026 on the <a href="https://www.swisstransfer.com/en" target="_blank" rel="noopener noreferrer">SwissTransfer website</a> and in <a href="https://www.infomaniak.com/en/support/faq/2557/send-files-using-swisstransfer-infomaniak" target="_blank" rel="noopener noreferrer">Infomaniak's guide</a>. It may change, so look at their pages before you decide. {{ config('filedrop.brand') }} is not affiliated with SwissTransfer or Infomaniak.</p>
</x-seo-page>
