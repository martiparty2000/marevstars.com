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
    await message.forward(forwardTo);

    const fromRaw = (message.from || '').trim();
    const fromLower = fromRaw.toLowerCase();
    const autoSubmitted = (message.headers.get('auto-submitted') || '').toLowerCase();
    const precedence = (message.headers.get('precedence') || '').toLowerCase();
    const suppress = (message.headers.get('x-auto-response-suppress') || '').toLowerCase();

    const blockedSenders = [
      'noreply',
      'no-reply',
      'mailer-daemon',
      'postmaster',
      'bounce',
      'notifications@',
      '@marevstars.com',
    ];
    if (
      !fromLower.includes('@') ||
      blockedSenders.some((token) => fromLower.includes(token)) ||
      (autoSubmitted && autoSubmitted !== 'no') ||
      ['bulk', 'list', 'junk', 'auto_reply'].includes(precedence) ||
      suppress.includes('all') ||
      suppress.includes('oof')
    ) {
      return;
    }

    const webhookUrl = (env.SITE_WEBHOOK_URL || 'https://marevstars.com/support/inbound-email/').trim();
    const secret = (env.SUPPORT_WEBHOOK_SECRET || '').trim();
    if (!secret) {
      console.log('[support-worker] SUPPORT_WEBHOOK_SECRET not set; forwarded only.');
      return;
    }

    const rawText = await new Response(message.raw).text();
    const plainBody = extractPlainText_(rawText);
    const subject = (message.headers.get('subject') || 'Ново запитване').trim();
    const messageId = (message.headers.get('message-id') || '').trim();

    ctx.waitUntil(
      fetch(webhookUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Support-Webhook-Secret': secret,
        },
        body: JSON.stringify({
          from_email: fromRaw,
          subject,
          text: plainBody || '(Съобщението няма текстов вариант)',
          message_id: messageId,
        }),
      })
    );
  },
};

function extractPlainText_(raw) {
  const splitIdx = raw.search(/\r?\n\r?\n/);
  const body = splitIdx !== -1 ? raw.slice(splitIdx).trim() : raw.trim();
  // Try pulling text/plain MIME part cleanly if multipart
  const plainMatch = body.match(/Content-Type:\s*text\/plain[\s\S]*?\r?\n\r?\n([\s\S]*?)(?:\r?\n--|$)/i);
  const candidate = plainMatch ? plainMatch[1] : body;
  return candidate
    .replace(/=\r?\n/g, '')
    .replace(/<[^>]+>/g, ' ')
    .replace(/\r\n/g, '\n')
    .trim()
    .slice(0, 1950);
}
