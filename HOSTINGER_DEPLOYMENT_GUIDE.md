# Hostinger Live Server Deployment Guide (Step-by-Step)
## Laravel Email Outreach Automation Platform

লোকালহোস্ট (`C:\xampp\htdocs\Email Outreach Automation`) থেকে প্রজেক্টটি Hostinger লাইভ সার্ভারে ডিপ্লয় করার জন্য নিচে স্টেপ-বাই-স্টেপ সহজ ও নিখুঁত গাইড দেওয়া হলো।

---

## ধাপ ১: লোকাল প্রজেক্ট ফাইল জিপ (ZIP) করা

1. লোকাল প্রজেক্ট ফোল্ডারে যান: `C:\xampp\htdocs\Email Outreach Automation`
2. **ডিপ্লয় করার আগে অপ্রয়োজনীয় ফাইল ক্লিনআপ করুন:**
   * `vendor/` ফোল্ডার এবং `.git/` ফোল্ডার বাদ দিন।
   * `storage/logs/laravel.log` খালি বা মুছে ফেলুন।
   * `storage/framework/views/*` এর ভিতরের ক্যাশ ভিউ ফাইলগুলো মুছে ফেলুন।
   * `bootstrap/cache/*.php` (যেমন: `config.php`, `routes-v7.php`, `packages.php`) মুছে ফেলুন, কারণ এগুলোতে লোকাল মেশিনের পাথ থাকে।
   * `database/database.sqlite`, `.phpunit.result.cache`, এবং লোকাল স্ক্রিপ্ট `START.bat`, `STOP.bat` বাদ দিন।
3. বাকি সব ফাইল ও ফোল্ডার সিলেক্ট করে একটি জিপ ফাইল বানান (যেমন: `email_outreach.zip`)।
   > *টিপ:* `vendor` ফোল্ডার অনেক বড় (হাজার হাজার ছোট ফাইল), তাই সার্ভারে জিপ আপলোড দ্রুত করার জন্য `vendor` বাদ দিয়ে জিপ করাই স্ট্যান্ডার্ড। লাইভ সার্ভারে গিয়ে `composer install` চালালেই সব ইনস্টল হয়ে যাবে।

---

## ধাপ ২: Hostinger File Manager-এ আপলোড ও এক্সট্র্যাক্ট

1. আপনার Hostinger hPanel-এ লগইন করুন এবং **Websites → Manage**-এ যান।
2. **File Manager** ওপেন করুন।
3. আপনি যদি মেইন ডোমেইনে রাখেন, তবে `public_html`-এ যাবেন। আর যদি সাব-ডোমেইনে (যেমন: `outreach.youragency.com`) রাখেন, তবে সেই ফোল্ডারে যান।
4. আপনার `email_outreach.zip` ফাইলটি আপলোড করুন এবং সেখানে **Extract** করুন।
5. **সবচেয়ে গুরুত্বপূর্ণ ধাপ (Document Root):**
   * Laravel-এর সিকিউরিটির জন্য ওয়েবসাইটের Document Root অবশ্যই প্রজেক্টের **`public`** ফোল্ডারে পয়েন্ট করতে হবে।
   * Hostinger hPanel-এ **Websites → General Settings / Domains**-এ গিয়ে Document Root পরিবর্তন করে `/public` দিন (যেমন: `domains/yourdomain.com/public_html/public`)।

---

## ধাপ ৩: Hostinger-এ MySQL ডাটাবেজ তৈরি

1. Hostinger hPanel-এ **Databases → Management**-এ যান।
2. একটি নতুন MySQL ডাটাবেজ তৈরি করুন:
   * **Database Name:** যেমন `u123456_outreach`
   * **Username:** যেমন `u123456_admin`
   * **Password:** একটি স্ট্রং পাসওয়ার্ড দিন (নোটপ্যাডে সেভ রাখুন)।
3. ডাটাবেজ ক্রিয়েট বাটনে ক্লিক করুন।

---

## ধাপ ৪: প্রোডাকশন `.env` ফাইল কনফিগারেশন

Hostinger File Manager-এ গিয়ে প্রজেক্টের রুট ডিরেক্টরিতে `.env` ফাইলটি এডিট করুন (বা `.env.example` থেকে `.env` কপি করুন):

```env
APP_NAME="InstaReach Cold Engine"
APP_ENV=production
APP_KEY=   # ধাপ ৫-এ php artisan key:generate কমান্ড দিয়ে ফ্রেশ কি তৈরি করবেন
APP_DEBUG=false
APP_URL=https://outreach.yourdomain.com

# প্রোডাকশন সিকিউরিটি সেটিংস (HTTPS ও Secure Cookie)
SYSTEM_FORCE_HTTPS=true
SESSION_SECURE_COOKIE=true

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=u123456_outreach
DB_USERNAME=u123456_admin
DB_PASSWORD=আপনার_ডাটাবেজ_পাসওয়ার্ড

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database

# সিডার অ্যাডমিন ক্রেডেনশিয়াল
ADMIN_EMAIL=contact@techpeakssolutions.com
ADMIN_PASSWORD=TechPeaksSolutins#@$

# Twilio Credentials (WebRTC Dialer & SMS Webhook Signature Verification)
TWILIO_ACCOUNT_SID=ACxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TWILIO_AUTH_TOKEN=your_twilio_auth_token
TWILIO_API_KEY=SKxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TWILIO_API_SECRET=your_twilio_api_secret
TWILIO_TWIML_APP_SID=APxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TWILIO_PHONE_NUMBER=+13642121696

# Google OAuth (Gmail API)
GOOGLE_CLIENT_ID=আপনার_ক্লায়েন্ট_আইডি.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=আপনার_ক্লায়েন্ট_সিক্রেট
GOOGLE_REDIRECT_URI=https://outreach.yourdomain.com/oauth/google/callback

# Dual Live Alerts
TELEGRAM_BOT_TOKEN=আপনার_টেলিগ্রাম_বট_টোকেন
TELEGRAM_CHAT_ID=আপনার_টেলিগ্রাম_চ্যাট_আইডি
DISCORD_WEBHOOK_URL=https://discord.com/api/webhooks/...
```

---

## ধাপ ৫: SSH টার্মিনালে ডিপেন্ডেন্সি ইন্সটল ও মাইগ্রেশন রান

Hostinger hPanel-এ **Advanced → SSH Access** এনাবেল করুন অথবা Hostinger টার্মিনাল ওপেন করে প্রজেক্ট ফোল্ডারে ঢুকুন:

```bash
# ১. প্রজেক্ট ডিরেক্টরিতে যান
cd domains/yourdomain.com/public_html

# ২. প্রোডাকশন প্যাকেজ ইন্সটল করুন
composer install --no-dev --optimize-autoloader

# ৩. ফ্রেশ এবং সিকিউর APP_KEY জেনারেট করুন
php artisan key:generate --force

# ৪. ডাটাবেজ টেবিল মাইগ্রেশন ও অ্যাডমিন সিড রান করুন
php artisan migrate --force --seed

# ৫. অপ্টিমাইজেশন ক্যাশ তৈরি করুন (দ্রুত লোডিংয়ের জন্য)
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

> **অ্যাডমিন লগইন তথ্য:**
> * **Email:** `contact@techpeakssolutions.com`
> * **Password:** `TechPeaksSolutins#@$`
> * সিডার রান করার পর এই ক্রেডেনশিয়াল দিয়েই অ্যাডমিন প্যানেলে লগইন করবেন।

---

## ধাপ ৬: Google Cloud Console-এ লাইভ Redirect URI আপডেট

1. [Google Cloud Console](https://console.cloud.google.com/)-এ যান।
2. **APIs & Services → Credentials**-এ যান।
3. আপনার OAuth 2.0 Client ID-টিতে ক্লিক করুন।
4. **Authorized redirect URIs** সেকশনে আপনার লাইভ সার্ভারের কলব্যাক লিংকটি অ্যাড করুন:
   ```text
   https://outreach.yourdomain.com/oauth/google/callback
   ```
5. **Save** ক্লিক করুন।

---

## ধাপ ৭: Twilio Console-এ লাইভ Webhook ও TwiML App আপডেট

লাইভ ডোমেইনে কল ও SMS পুশ নোটিফিকেশন রিয়েল-টাইমে আসার জন্য Twilio Console-এ লাইভ ডোমেইনের URL বসান:

1. [Twilio Console](https://console.twilio.com/)-এ যান।
2. **Phone Numbers → Manage → Active Numbers**-এ গিয়ে আপনার নাম্বারে ক্লিক করুন:
   * **Voice Configuration:**
     * "A CALL COMES IN": Select **TwiML App** → Choose your TwiML App (`InstaReach WebRTC Dialer` / `APxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx`)
     * অথবা Webhook: `https://outreach.yourdomain.com/dialer/voice/incoming` (HTTP POST)
   * **Messaging Configuration:**
     * "A MESSAGE COMES IN": Webhook → `https://outreach.yourdomain.com/webhooks/twilio/sms` (HTTP POST)
3. **Voice → TwiML → TwiML Apps**-এ যান:
   * আপনার তৈরি করা অ্যাপে ক্লিক করুন।
   * **Voice Request URL:** `https://outreach.yourdomain.com/dialer/voice/outgoing` (HTTP POST)
   * **Voice Status Callback URL:** `https://outreach.yourdomain.com/dialer/voice/status` (HTTP POST)
   * Save করুন।
4. **Twilio Webhook Security (HMAC-SHA1 Signature):** আপনার সিস্টেমে `VerifyTwilioWebhookSignature` মিডলওয়্যার সক্রিয় করা আছে। Twilio থেকে আসা প্রতিটি Incoming Call এবং SMS-এর `X-Twilio-Signature` হেডার আপনার `.env`-এর `TWILIO_AUTH_TOKEN` দিয়ে ক্রিপ্টোগ্রাফিক্যালি যাচাই হবে। ফলে বাইরে থেকে কোনো ভুয়া রিকোয়েস্ট বা নকল ডেটা আসার সুযোগ নেই।
5. **HTTPS / SSL সতর্কতা:** ব্রাউজার WebRTC Softphone দিয়ে মাইক্রোফোন এক্সেস এবং লাইভ কলিং করার জন্য **SSL (HTTPS)** বাধ্যতামূলক। Hostinger-এ বিনামূল্যে লাইফটাইম SSL চালু করে নেবেন।

---

## ধাপ ৮: Hostinger cPanel / hPanel-এ ২টি ক্রন জব সেটআপ (Overlap-Safe & Standard)

Hostinger hPanel-এ **Advanced → Cron Jobs**-এ যান। সেখানে **Custom** সিলেক্ট করে নিচের ২টি ক্রন জব যোগ করুন (Laravel Scheduler নিজেই ভেতর থেকে ক্যাম্পেইন সেন্ড, জিমেইল রিপ্লাই সিঙ্ক, র‍্যাম্প-আপ এবং ব্যাকআপ নির্ভুলভাবে হ্যান্ডেল করে):

### ক্রন ১: Central Automation Scheduler (প্রতি ১ মিনিট)
* **Type:** Custom
* **Command:**
  ```bash
  * * * * * /usr/bin/php /home/u123456/domains/yourdomain.com/public_html/artisan schedule:run >> /dev/null 2>&1
  ```
  *(এটি Laravel-এর সেন্ট্রাল শিডিউলার। এটি প্রতি মিনিটে ডিউ হওয়া ইমেইল পাঠানো `campaign:dispatch`, প্রতি ২ মিনিটে জিমেইল রিপ্লাই ও বাউন্স ডিটেকশন `mailboxes:sync`, দৈনিক র‍্যাম্প-আপ এবং অটো ডাটাবেজ ব্যাকআপ উইদাউট-ওভারল্যাপিং সেফটি লক সহকারে স্বয়ংক্রিয়ভাবে চালায়।)*

### ক্রন ২: Background Queue Worker (প্রতি ১ মিনিট, ৫৫ সেকেন্ডে টাইম-বক্সড)
* **Type:** Custom
* **Command:**
  ```bash
  * * * * * /usr/bin/php /home/u123456/domains/yourdomain.com/public_html/artisan queue:work --queue=send,default --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1
  ```
  *(এটি ব্যাকগ্রাউন্ডে এআই ড্রাফট তৈরি এবং ইমেইল কিউ প্রসেস করবে। ৫৫ সেকেন্ডে নিজ থেকেই প্রসেস বন্ধ হয়ে ফ্রেশ হবে, তাই Hostinger-এর ২ মিনিটের লিমিট কখনোই ভাঙবে না।)*

> **নোট:** আপনার Hostinger-এর সঠিক PHP পাথ দেখতে Cron Jobs পেজের ওপরে লেখা নোটিশটি খেয়াল করবেন (সাধারণত `/usr/bin/php` বা `/usr/local/bin/php` হয়)। ডুপ্লিকেট ক্রন হিসেবে আলাদা করে `mailboxes:sync` দেওয়ার প্রয়োজন নেই, কারণ ক্রন ১ (`schedule:run`) স্বয়ংক্রিয়ভাবেই এটি প্রতি ২ মিনিটে কনফ্লিক্ট-মুক্তভাবে চালায়।

---

## ধাপ ৯: ভেরিফিকেশন ও লাইভ টেস্ট চেকলিস্ট

* [ ] ব্রাউজারে `https://outreach.yourdomain.com/login` ওপেন হচ্ছে কি না চেক করুন।
* [ ] অ্যাডমিন ক্রেডেনশিয়াল (`contact@techpeakssolutions.com` / `TechPeaksSolutins#@$`) দিয়ে সফলভাবে লগইন করুন।
* [ ] **Mailboxes** পেজে গিয়ে **Connect Gmail** বাটনে ক্লিক করে প্রথম জিমেইল অ্যাকাউন্টটি কানেক্ট করুন।
* [ ] **Settings** পেজে গিয়ে আপনার টেলিগ্রাম বট টোকেন বা ডিসকর্ড ওয়েব হুক দিয়ে **Send Test Alert Ping** বাটনে ক্লিক করে ফোনে টেস্ট মেসেজ পান কি না নিশ্চিত হোন।
* [ ] ১টি টেস্ট লিড দিয়ে ক্যাম্পেইন তৈরি করে অ্যান্ড-টু-অ্যান্ড টেস্ট করুন।

**অভিনন্দন! আপনার প্ল্যাটফর্মটি এখন সম্পূর্ণ লাইভ এবং সম্পূর্ণ স্বয়ংক্রিয়ভাবে পরিচালিত হওয়ার জন্য প্রস্তুত।**
