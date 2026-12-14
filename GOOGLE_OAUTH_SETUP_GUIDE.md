# Google Cloud Console OAuth Setup Guide (Step-by-Step)
## জিমেইল কানেক্ট করার জন্য ৩ মিনিটের গাইড

আপনার প্ল্যাটফর্মে `@gmail.com` অ্যাকাউন্ট কানেক্ট করতে Google Cloud Console থেকে **Client ID** ও **Client Secret** তৈরি করার সম্পূর্ণ নির্দেশিকা নিচে দেওয়া হলো:

---

### ধাপ ১: Google Cloud Console-এ যাওয়া
1. ব্রাউজারে যান: 👉 **[Google Cloud Console Credentials](https://console.cloud.google.com/apis/credentials)**
2. আপনি যে জিমেইল অ্যাকাউন্টে প্রজেক্ট তৈরি করতে চান সেটি দিয়ে লগইন করুন।
3. ওপরে বামপাশে ড্রপডাউন থেকে **New Project**-এ ক্লিক করে একটি প্রজেক্ট বানান (নাম দিন: `Outreach Platform`) এবং সেটি সিলেক্ট করুন।

---

### ধাপ ২: Gmail API চালু করা (Enable Gmail API)
1. বাম পাশের মেনু থেকে **APIs & Services → Library**-তে যান (অথবা সার্চ বারে লিখুন `Gmail API`)।
2. **Gmail API** সিলেক্ট করে **ENABLE** বাটনে ক্লিক করুন।

---

### ধাপ ৩: OAuth Consent Screen কনফিগারেশন
1. বাম পাশের মেনু থেকে **APIs & Services → OAuth consent screen**-এ যান।
2. **User Type:** সিলেক্ট করুন **External** এবং **Create** দিন।
3. ফর্মটি পূরণ করুন:
   * **App name:** `Agency Outreach`
   * **User support email:** আপনার জিমেইল সিলেক্ট করুন।
   * **Developer contact information:** আপনার জিমেইল লিখুন।
4. **Save and Continue** দিন।
5. **Scopes সেকশন:**
   * **Add or Remove Scopes**-এ ক্লিক করে ফিল্টারে সার্চ করুন `gmail`।
   * নিচের দুটি স্কোপ সিলেক্ট করে টিক দিন:
     * `.../auth/gmail.send` (Send emails on your behalf)
     * `.../auth/gmail.modify` (Read and modify email messages)
     * `.../auth/userinfo.email`
   * **Update** ক্লিক করে **Save and Continue** দিন।
6. **Publishing Status (অত্যন্ত গুরুত্বপূর্ণ):**
   * Consent screen-এ ফিরে গিয়ে **PUBLISH APP** বাটনে ক্লিক করে দিন (যাতে আপনার রিফ্রেশ টোকেন ৭ দিনে এক্সপায়ার না হয়)।

---

### ধাপ ৪: OAuth Client ID তৈরি করা
1. বাম পাশের মেনু থেকে **APIs & Services → Credentials**-এ যান।
2. ওপরে **+ CREATE CREDENTIALS** ক্লিক করে **OAuth client ID** সিলেক্ট করুন।
3. **Application type:** সিলেক্ট করুন **Web application**।
4. **Name:** দিন `Email Outreach Local`।
5. **Authorized redirect URIs (খুব সতর্কতার সাথে):**
   নিচে **+ ADD URI** বাটনে ক্লিক করে নিচের দুটি লিংকই বসিয়ে দিন:
   * লিংক ১:
     ```text
     http://127.0.0.1:8000/oauth/google/callback
     ```
   * লিংক ২:
     ```text
     http://localhost:8000/oauth/google/callback
     ```
   *(ভবিষ্যতে যখন Hostinger লাইভ ডোমেইনে তুলবেন, তখন এখানে আপনার লাইভ লিংক `https://yourdomain.com/oauth/google/callback` অ্যাড করবেন।)*
6. **CREATE** বাটনে ক্লিক করুন।

---

### ধাপ ৫: Client ID ও Secret আপনার প্রজেক্টের `.env` ফাইলে বসানো
একটি পপআপ স্ক্রিনে আপনার **Client ID** এবং **Client Secret** দেখতে পাবেন। সেগুলো কপি করে প্রজেক্টের `.env` ফাইলে বসিয়ে দিন:

```env
GOOGLE_CLIENT_ID=123456789-abcdefgh.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxxxxxxxxxxx
```

ফাইলটি সেভ করে ব্রাউজারে আপনার অ্যাপের **Mailboxes** পেজে গিয়ে **Connect Gmail** বাটনে ক্লিক করলেই মুহূর্তেই গুগল লগইন কনসেন্ট স্ক্রিন চলে আসবে!
