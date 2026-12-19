/**
 * Marev Stars FC — Cloudflare Email Worker (Forward + Django Admin Support Ticket Sync)
 *
 * How to enable in Cloudflare Dashboard:
 * 1. Workers & Pages -> Create Worker -> name it `marevstars-support-autoreply`.
 * 2. Paste this entire file -> Deploy.
 * 3. Worker Settings -> Variables and Secrets -> Add Secret:
 *      SUPPORT_WEBHOOK_SECRET = <same secret as SUPPORT_WEBHOOK_SECRET in /opt/marevstars/.env>
 *      FORWARD_TO             = marevstars.support@gmail.com
 *      SITE_WEBHOOK_URL       = https://marevstars.com/support/inbound-email/
 * 4. Compute -> Email Service -> Email Routing -> Routing rules for `marevstars.com`:
 *      Edit `support@marevstars.com` -> Action: `Send to a Worker` -> pick `marevstars-support-autoreply` -> Save.
 * 5. (Important if Cloudflare Human Check / Under Attack is enabled):
 *      In Security -> Security rules -> exclude `URI Path` `equals` `/support/inbound-email/`.
 */
export default {
  async email(message, env, ctx) {
    const forwardTo = (env.FORWARD_TO || 'marevstars.support@gmail.com').trim();
    const webhookUrl = (env.SITE_WEBHOOK_URL || 'https://marevstars.com/support/inbound-email/').trim();
    const secret = (env.SUPPORT_WEBHOOK_SECRET || '').trim();

    let rawText = '';
    try {
      rawText = await new Response(message.raw).text();
    } catch (err) {
      console.error('[support-worker] failed reading raw body:', err);
    }

    try {
      await message.forward(forwardTo);
    } catch (err) {
      console.error('[support-worker] message.forward failed:', err);
    }

    const envelopeFrom = (message.from || '').trim();
    const headerFrom = (message.headers.get('from') || '').trim();
    const extractAddr = (val) => {
      const m = val.match(/<([^>]+)>/);
      return (m ? m[1] : val).trim().toLowerCase();
    };
    const envelopeAddr = extractAddr(envelopeFrom);
    const headerAddr = extractAddr(headerFrom);
    const primaryFrom = headerFrom && headerAddr.includes('@') ? headerFrom : envelopeFrom;
    const primaryAddr = headerAddr.includes('@') ? headerAddr : envelopeAddr;
    const envelopeDomain = envelopeAddr.includes('@') ? envelopeAddr.split('@').pop() : '';
    const headerDomain = headerAddr.includes('@') ? headerAddr.split('@').pop() : '';

    const autoSubmitted = (message.headers.get('auto-submitted') || '').toLowerCase();
    const precedence = (message.headers.get('precedence') || '').toLowerCase();
    const suppress = (message.headers.get('x-auto-response-suppress') || '').toLowerCase();
    const contentType = (message.headers.get('content-type') || '').toLowerCase();

    const trustedSystemDomains = [
      'accounts.google.com',
      'google.com',
      'mypos.com',
      'mypos.eu',
      'cloudflare.com',
      'notify.cloudflare.com',
      'resend.com',
    ];
    const matchesDomain = (dom, list) => !!dom && list.some((t) => dom === t || dom.endsWith('.' + t));
    const isTrustedSystem =
      matchesDomain(headerDomain, trustedSystemDomains) ||
      matchesDomain(envelopeDomain, trustedSystemDomains);

    const internalBlocked = ['@marevstars.com', '@resend.marevstars.com'];
    const dsnBlocked = ['mailer-daemon@', 'postmaster@'];
    const isInternalOrDsn =
      internalBlocked.some((t) => primaryAddr.includes(t) || envelopeAddr.includes(t)) ||
      dsnBlocked.some((t) => primaryAddr.startsWith(t) || envelopeAddr.startsWith(t)) ||
      contentType.includes('delivery-status') ||
      (!isTrustedSystem && (envelopeAddr.includes('bounce') || primaryAddr.includes('bounce')));

    const autoSenders = [
      'noreply',
      'no-reply',
      'do-not-reply',
      'donotreply',
      'notifications@',
    ];
    if (
      !primaryAddr.includes('@') ||
      isInternalOrDsn ||
      (!isTrustedSystem && (
        autoSenders.some((token) => primaryAddr.includes(token)) ||
        (autoSubmitted && autoSubmitted !== 'no') ||
        ['bulk', 'list', 'junk', 'auto_reply'].includes(precedence) ||
        suppress.includes('all') ||
        suppress.includes('oof')
      ))
    ) {
      return;
    }

    if (!secret) {
      console.log('[support-worker] SUPPORT_WEBHOOK_SECRET not set; forwarded only.');
      return;
    }

    const mimePayload = rawText ? extractMimePayload_(rawText) : { text: '', images: [] };
    const plainBody = mimePayload.text;
    const subject = (message.headers.get('subject') || 'Ново запитване').trim();
    const messageId = (message.headers.get('message-id') || '').trim();
    const inReplyTo = (message.headers.get('in-reply-to') || '').trim();
    const references = (message.headers.get('references') || '').trim();

    try {
      const res = await fetch(webhookUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Support-Webhook-Secret': secret,
        },
        body: JSON.stringify({
          from_email: primaryFrom,
          subject,
          text: plainBody || (mimePayload.images.length ? '' : `(${subject})`),
          attachments: mimePayload.images,
          message_id: messageId,
          in_reply_to: inReplyTo,
          references,
        }),
      });
      console.log('[support-worker] webhook response:', res.status);
    } catch (err) {
      console.error('[support-worker] webhook fetch failed:', err);
    }
  },
};

function decodeBase64Utf8_(b64) {
  try {
    const clean = b64.replace(/\s+/g, '');
    const bin = atob(clean);
    const bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    return new TextDecoder('utf-8', { fatal: false }).decode(bytes);
  } catch {
    return b64;
  }
}

function decodeQuotedPrintableUtf8_(qp) {
  const unfolded = qp.replace(/=\r?\n/g, '');
  const bytes = [];
  for (let i = 0; i < unfolded.length; i++) {
    if (unfolded[i] === '=' && /^[0-9A-Fa-f]{2}$/.test(unfolded.slice(i + 1, i + 3))) {
      bytes.push(parseInt(unfolded.slice(i + 1, i + 3), 16));
      i += 2;
    } else {
      const code = unfolded.charCodeAt(i);
      bytes.push(code <= 0xff ? code : 0x3f);
    }
  }
  return new TextDecoder('utf-8', { fatal: false }).decode(new Uint8Array(bytes));
}

function decodePart_(headers, body) {
  const encMatch = headers.match(/Content-Transfer-Encoding:\s*([^\r\n;]+)/i);
  const enc = (encMatch ? encMatch[1] : '').trim().toLowerCase();
  if (enc === 'base64') return decodeBase64Utf8_(body);
  if (enc === 'quoted-printable') return decodeQuotedPrintableUtf8_(body);
  return body;
}

function collectMimeData_(raw, acc, depth = 0) {
  if (depth > 5) return;
  const splitIdx = raw.search(/\r?\n\r?\n/);
  if (splitIdx === -1) {
    if (!acc.plain) acc.plain = raw.trim();
    return;
  }
  const headers = raw.slice(0, splitIdx);
  const body = raw.slice(splitIdx).replace(/^\r?\n\r?\n/, '');
  const boundaryMatch = headers.match(/boundary=(?:"([^"]+)"|([^\s;]+))/i);
  if (boundaryMatch) {
    const boundary = boundaryMatch[1] || boundaryMatch[2];
    const parts = body.split(`--${boundary}`);
    for (const part of parts) {
      const trimmed = part.trim();
      if (!trimmed || trimmed === '--') continue;
      collectMimeData_(trimmed, acc, depth + 1);
    }
    return;
  }
  const typeMatch = headers.match(/Content-Type:\s*([^\r\n;]+)/i);
  const ctype = (typeMatch ? typeMatch[1] : 'text/plain').trim().toLowerCase();
  if (ctype === 'text/plain' && !acc.plain) {
    acc.plain = decodePart_(headers, body);
    return;
  }
  if (ctype === 'text/html' && !acc.html) {
    acc.html = decodePart_(headers, body);
    return;
  }
  const allowedImgMimes = ['image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'image/webp'];
  if (allowedImgMimes.includes(ctype) && acc.images.length < 3) {
    const encMatch = headers.match(/Content-Transfer-Encoding:\s*([^\r\n;]+)/i);
    const enc = (encMatch ? encMatch[1] : '').trim().toLowerCase();
    if (enc === 'base64') {
      const cleanB64 = body.replace(/\s+/g, '');
      if (cleanB64.length > 32 && cleanB64.length <= 3500000) {
        const fnMatch = headers.match(/filename\*?=(?:UTF-8''|"?)([^"\r\n;]+)/i) || headers.match(/name="?([^"\r\n;]+)/i);
        let filename = fnMatch ? fnMatch[1].trim() : '';
        try { filename = decodeURIComponent(filename); } catch {}
        if (!filename) {
          const ext = ctype === 'image/jpeg' || ctype === 'image/jpg' ? 'jpg' : ctype.split('/')[1];
          filename = `image.${ext}`;
        }
        acc.images.push({
          filename,
          mime: ctype === 'image/jpg' ? 'image/jpeg' : ctype,
          content_b64: cleanB64,
        });
      }
    }
  }
}

function extractMimePayload_(raw) {
  const acc = { plain: '', html: '', images: [] };
  collectMimeData_(raw, acc, 0);
  const candidate = acc.plain || acc.html || '';
  const text = candidate
    .replace(/<head[\s\S]*?<\/head>/gi, ' ')
    .replace(/<style[\s\S]*?<\/style>/gi, ' ')
    .replace(/<script[\s\S]*?<\/script>/gi, ' ')
    .replace(/<[^>]+>/g, ' ')
    .replace(/&nbsp;/gi, ' ')
    .replace(/&amp;/gi, '&')
    .replace(/\r\n/g, '\n')
    .replace(/[ \t]{2,}/g, ' ')
    .replace(/\n{3,}/g, '\n\n')
    .trim()
    .slice(0, 4000);
  return { text, images: acc.images };
}
