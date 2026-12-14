=== AT Captcha Guard ===
Contributors: antrandigital
Donate link: https://antrandigital.com/paypal
Tags: captcha, recaptcha, spam, contact form 7, comments
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop spam with Google reCAPTCHA v2 or v3 on comments, Contact Form 7, login, registration and lost password forms.

== Description ==

AT Captcha Guard adds Google reCAPTCHA (v2 checkbox or v3 invisible score) to the forms that attract the most spam. Pick the places you want to protect with simple checkboxes – no coding needed.

**Where it works**

* **Comments** – the captcha appears right above the "Post Comment" button. If the box is not ticked or verification fails, the error is shown in the form itself (no WordPress error page) and the text the visitor typed is kept.
* **Contact Form 7** – auto insert into every form (right above the submit button), or turn auto insert off and place the `[atcaptcha]` form-tag only where you need it. You can also exclude forms by ID.
* **Login, Registration and Lost password** on `wp-login.php`.
* **Any custom form** – with the `[atcaptcha action="contact"]` shortcode, or the `atcaptcha_field()` / `atcaptcha_verify()` PHP functions.

**Features**

* reCAPTCHA v2 ("I'm not a robot" checkbox) with light/dark theme and normal/compact size.
* reCAPTCHA v3 (invisible) with an adjustable score threshold and per-form action names.
* Optional hiding of the v3 badge – the required Google notice is added under the form automatically.
* Built-in key tester on the settings page: shows whether your keys work, the domain and the v3 score.
* Scripts load only on pages that actually show a captcha.
* Option to load from `recaptcha.net` where `google.com` is blocked.
* Custom error messages, language override, skip comments for logged-in users.
* Emergency switch: `define( 'ATCAPTCHA_DISABLE', true );` in `wp-config.php`.
* Translation ready (translations are managed on translate.wordpress.org).

**Author:** [An Tran Digital](https://antrandigital.com/)

== External services ==

This plugin connects to the **Google reCAPTCHA** service, which is required to tell humans and bots apart. Without it, the plugin cannot work.

* **What is sent and when:** on pages that show a captcha (the locations you enable, plus the plugin's settings page), the visitor's browser loads the reCAPTCHA script from `https://www.google.com/recaptcha/api.js` (or `https://www.recaptcha.net/recaptcha/api.js` if you enable that option). Google's script collects information about the device and user interaction according to Google's own policies. When a protected form is submitted, your server sends the captcha response token, your Secret key and the visitor's IP address to `https://www.google.com/recaptcha/api/siteverify` (or the `recaptcha.net` equivalent) to check the result.
* **Nothing is sent** until you enter your own Site key and Secret key and enable at least one location.
* **Service provider:** Google LLC.
* Google Terms of Service: https://policies.google.com/terms
* Google Privacy Policy: https://policies.google.com/privacy
* reCAPTCHA documentation: https://developers.google.com/recaptcha

The plugin itself does not collect, store or send any data to the plugin author.

== Installation ==

1. In WordPress go to **Plugins → Add New**, search for "AT Captcha Guard", then click **Install** and **Activate**. (Or upload the `at-captcha-guard` folder to `/wp-content/plugins/`.)
2. Go to **Settings → AT Captcha Guard**.
3. Choose v2 or v3 and paste your Site key + Secret key (create them at https://www.google.com/recaptcha/admin/create – v2 and v3 keys are different).
4. Tick the places where the captcha should appear, click **Save Changes**, then click **Test keys**.

== Frequently Asked Questions ==

= Do I need a Google account? =

Yes. reCAPTCHA keys are free and are created in the Google reCAPTCHA admin console with your Google account.

= How do I add the captcha to only some Contact Form 7 forms? =

Untick "Contact Form 7 – auto insert" and put `[atcaptcha]` in the forms you want to protect, usually right above `[submit]`.

= I am locked out of the login page. What do I do? =

Add `define( 'ATCAPTCHA_DISABLE', true );` to `wp-config.php`, log in, fix the keys, then remove the line.

= Contact Form 7 says the form cannot be sent =

If Contact Form 7's own reCAPTCHA integration (Contact → Integration) is enabled, remove the keys there – two reCAPTCHA scripts on the same page conflict. The plugin shows a warning when it detects this.

= I use a cache or JS optimisation plugin =

Exclude `recaptcha` and `atcaptcha` from JavaScript combining / delaying.

= Why does "skip for logged-in users" only apply to comments? =

Contact Form 7 submits forms without login information, so the plugin cannot tell users apart there.

= I used "ATD reCAPTCHA" before. Will my settings move over? =

Yes. On activation, AT Captcha Guard copies the old settings if it finds them, and the old `[atd_recaptcha]` shortcode / CF7 tag keeps working. Deactivate the old plugin afterwards.

= Hooks for developers =

* `atcaptcha_fail_open` (filter, bool) – let submissions through when Google cannot be reached (default false).
* `atcaptcha_client_ip` (filter, string) – change the IP sent to Google (e.g. behind Cloudflare).
* `atcaptcha_verified` (action) – runs after every verification.

== Screenshots ==

1. Settings page – choose reCAPTCHA v2 or v3 and enter your keys.
2. Choose where the captcha appears, plus other options.
3. Captcha above the "Post Comment" button, with an inline error message.
4. Built-in key tester and the Donate section.

== Changelog ==

= 1.2.1 =
* Activation only stores default settings: no output, no remote requests.
* Translations are now delivered by translate.wordpress.org (bundled .po/.mo files and load_plugin_textdomain() removed).
* Admin notices only appear on the Plugins screen, the plugin settings page and Contact Form 7 screens.
* Login screen width is only adjusted when the captcha box is present.
* The frontend script stops waiting for Google after 30 seconds if the reCAPTCHA script is blocked.

= 1.2.0 =
* Renamed to AT Captcha Guard (slug `at-captcha-guard`), new `[atcaptcha]` shortcode and `atcaptcha_` prefix.
* Settings are migrated automatically from ATD reCAPTCHA; legacy shortcode still works.
* All strings in English, translation ready.
* Admin styles moved to an enqueued stylesheet.
* Added a Donate section on the settings page.

= 1.1.0 =
* Inline error messages for comments; refills the comment text after a failed verification.
* Contact Form 7 auto insert above the submit button, with form exclusions.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.2.1 =
Cleaner activation and translations through translate.wordpress.org.

= 1.2.0 =
New name and prefix. Settings are migrated automatically. Use `[atcaptcha]` in new forms.
