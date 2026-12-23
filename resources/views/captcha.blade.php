{{--
    Riquadro isolato di Cloudflare Turnstile, servito da un'origine dedicata (App\Support\CaptchaFrame).
    Manda alla pagina che lo contiene solo { source, type, token }; riceve solo "reset".
--}}
<!DOCTYPE html>
<html lang="{{ $config['lang'] === 'auto' ? 'en' : $config['lang'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Turnstile</title>
    <style>html, body { margin: 0; padding: 0; background: transparent; overflow: hidden; }</style>
</head>
<body>
    <div id="widget"></div>
    <script>
        (function () {
            'use strict';
            const cfg = @js($config);
            let widget = null;

            // Il browser consegna il messaggio solo se la pagina è una delle nostre. Firefox non ha
            // ancestorOrigins: lì si prova con tutti gli indirizzi del sito.
            const parent = window.location.ancestorOrigins?.[0];
            const targets = cfg.parents.includes(parent) ? [parent] : cfg.parents;
            const send = (type, token) => targets.forEach((origin) => {
                try { window.parent.postMessage({ source: 'flashsend-captcha', type, token: token || null }, origin); } catch (_) {}
            });

            window.flashsendCaptchaReady = () => {
                widget = window.turnstile.render('#widget', {
                    sitekey: cfg.siteKey,
                    action: cfg.action,
                    theme: 'dark',
                    language: cfg.lang,
                    callback: (token) => send('token', token),
                    'expired-callback': () => send('expired'),
                    'error-callback': () => send('error'),
                });
                send('ready');
            };

            window.addEventListener('message', (e) => {
                if (e.source !== window.parent || !cfg.parents.includes(e.origin)) return;
                if (e.data === 'reset' && widget !== null) window.turnstile.reset(widget);
            });
        })();
    </script>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=flashsendCaptchaReady" async defer></script>
</body>
</html>
