-- RVC-ONE (workspace.rvc.ac.th) now sits behind a Cloudflare tunnel that
-- answers plain http with a 301 to https. The server-to-server token verify
-- does not follow redirects, so an http:// URL saved at /admin/settings made
-- every SSO login fail with "bad response". Move saved gateway URLs to https.
-- Idempotent: rows already on https are untouched.
UPDATE settings
   SET value = CONCAT('https://', SUBSTRING(value, 8))
 WHERE `key` IN ('oa_authorize_url', 'oa_verify_token_url')
   AND value LIKE 'http://workspace.rvc.ac.th/%';
