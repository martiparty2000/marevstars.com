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

    const fromRaw = (message.from || '').trim();
    const fromLower = fromRaw.toLowerCase();
    const autoSubmitted = (message.headers.get('auto-submitted') || '').toLowerCase();
    const precedence = (message.headers.get('precedence') || '').toLowerCase();
    const suppress = (message.headers.get('x-auto-response-suppress') || '').toLowerCase();

    const alwaysBlockedSenders = [
      'mailer-daemon',
      'postmaster',
      'bounce',
      '@marevstars.com',
      '@resend.marevstars.com',
    ];
    const trustedSystemDomains = [
      'accounts.google.com',
      'google.com',
      'mypos.com',
      'mypos.eu',
      'cloudflare.com',
      'notify.cloudflare.com',
      'resend.com',
    ];
    const fromDomain = fromLower.includes('@') ? fromLower.split('@').pop() : '';
    const isTrustedSystem = trustedSystemDomains.some(
      (dom) => fromDomain === dom || fromDomain.endsWith('.' + dom)
    );
    const autoSenders = [
      'noreply',
      'no-reply',
      'notifications@',
    ];
    if (
      !fromLower.includes('@') ||
      alwaysBlockedSenders.some((token) => fromLower.includes(token)) ||
      (!isTrustedSystem && (
        autoSenders.some((token) => fromLower.includes(token)) ||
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

    const plainBody = rawText ? extractPlainText_(rawText) : '';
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
          from_email: fromRaw,
          subject,
          text: plainBody || `(${subject})`,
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

function findMimePart_(raw, depth = 0) {
  if (depth > 4) return null;
  const splitIdx = raw.search(/\r?\n\r?\n/);
  if (splitIdx === -1) return { plain: raw.trim(), html: '' };
  const headers = raw.slice(0, splitIdx);
  const body = raw.slice(splitIdx).replace(/^\r?\n\r?\n/, '');
  const boundaryMatch = headers.match(/boundary=(?:"([^"]+)"|([^\s;]+))/i);
  if (boundaryMatch) {
    const boundary = boundaryMatch[1] || boundaryMatch[2];
    const parts = body.split(`--${boundary}`);
    let fallbackHtml = '';
    for (const part of parts) {
      const trimmed = part.trim();
      if (!trimmed || trimmed === '--') continue;
      const res = findMimePart_(trimmed, depth + 1);
      if (res && res.plain) return res;
      if (res && res.html && !fallbackHtml) fallbackHtml = res.html;
    }
    return { plain: '', html: fallbackHtml };
  }
  const typeMatch = headers.match(/Content-Type:\s*([^\r\n;]+)/i);
  const ctype = (typeMatch ? typeMatch[1] : 'text/plain').trim().toLowerCase();
  const decoded = decodePart_(headers, body);
  if (ctype === 'text/plain') return { plain: decoded, html: '' };
  if (ctype === 'text/html') return { plain: '', html: decoded };
  return null;
}

function extractPlainText_(raw) {
  const found = findMimePart_(raw);
  const candidate = (found && (found.plain || found.html)) || raw;
  return candidate
    .replace(/<[^>]+>/g, ' ')
    .replace(/\r\n/g, '\n')
    .trim()
    .slice(0, 1950);
}
