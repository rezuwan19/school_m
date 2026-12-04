# ম্যানুয়াল টেস্ট চেকলিস্ট (v0.1.2)

`./install.sh --demo` এর পর। সবার পাসওয়ার্ড `ChangeMe123!`। UI ইংরেজি; নিচে বোতাম/শিরোনাম ইংরেজিতেই লেখা।

## ১. স্বয়ংক্রিয় টেস্ট
`docker compose exec app php artisan test` — সব সবুজ হওয়ার কথা। লাল হলে পুরো এরর আমাকে পাঠান।

## ২. ক্লাস ও ভর্তি
1. `admin@school.test` → Students → "+ New admission": ক্লাস তালিকায় **KG** আছে কি দেখুন।
2. KG-তে ভর্তি দিন → সংরক্ষণের পর স্থায়ী আইডি (যেমন `S0000075`) দেখাবে।

## ৩. ফির তালিকা (accountant@school.test)
1. Fees → **Fee structure**: ডেমো টাকা বসানো আছে (মাসিক ৩০০ + ২০×ক্লাস, ভর্তি ১০০০, পরীক্ষা ৩০০, সেশন ৫০০)। কয়েকটা বদলে Save করুন; খালি বা 0 রাখলে সেই ফি নেই।
2. উপরে বছর `2025` বেছে "Copy amounts from another year" দিয়ে `2026` থেকে কপি করুন; যে ঘরে টাকা আগে থেকে আছে তা বদলায় না।

## ৪. অটো ইনভয়েস
1. Fees → **Generate invoices** → Monthly tuition → মাস `2027-03`, শেষ তারিখ → **Preview**: "would create N invoice(s), total ৳ X" দেখাবে, কিছু তৈরি হবে না (Dues-এ দেখে নিন)।
2. **Generate**: তৈরি হবে। আবার **Generate**: "Created 0 … Already existed: N" (ডুপ্লিকেট নয়)।
3. একটি ক্লাস বেছে নিয়ে চালান: শুধু ওই ক্লাসের শিক্ষার্থীদের জন্য।
4. Exam fee: নাম `Half Yearly` দিয়ে; আবার `half yearly` দিয়ে চালালে ডুপ্লিকেট হবে না।

## ৫. দেরির ফি শুধু মাসিকে
1. Settings: Late fee type = `flat`, amount = `50` (বা আপনার নিয়ম)।
2. শেষ তারিখ পেরোনো একটি **Monthly tuition** ইনভয়েস: Dues-এ "Late fee 50.00" দেখাবে।
3. শেষ তারিখ পেরোনো **Exam fee** বা **Session charge**: overdue ট্যাগ থাকবে, কিন্তু Late fee `-`।

## ৬. ভর্তির সময় ফি
1. principal বা accountant দিয়ে নতুন ভর্তি, "Create the admission fee and session charge invoices now" টিক দেওয়া → সংরক্ষণের পরের বার্তায় তৈরি হওয়া ইনভয়েস দেখাবে (Admission fee ও Session charge, শেষ তারিখ = ভর্তির তারিখ + Settings-এর দিন)।
2. টিক না দিলে কোনো ইনভয়েস হবে না।

## ৭. টাকা নেওয়া ও রসিদ
1. Fees পাতায় ID টাইপ → "Open student" → "Take payment (cash)" → আংশিক টাকা → রসিদ খুলুন (ফির ধরন, আদায়কারীর নাম, বাকি দেখাবে)।
2. বকেয়ার চেয়ে বেশি টাকা দিলে ত্রুটি আসবে।

## ৮. রিপোর্ট
1. **Dues**: ক্লাস, ফির ধরন, "Overdue only" ফিল্টার; "Download CSV" Excel-এ ঠিকমতো খোলে কি দেখুন।
2. **Collection report**: আজকের তারিখে মোট = আজকের রসিদের যোগফল। "By fee type / By collector" মিলিয়ে দেখুন। Print ও CSV।

## ৯. রোল অনুযায়ী অ্যাক্সেস
| লগইন | আশা |
|---|---|
| accountant, principal | Fees-এর সব পাতা খোলে; accountant ছাড় দিতে পারে না |
| teacher (যেকোনো) | Fees লিংক নেই; `/fees/structure` সরাসরি খুললে 403 |
স্ক্যানে: accountant → "Take payment (cash)" আছে, রেজাল্ট নেই; classteacher → রেজাল্ট ও "Contact details" আছে, টাকা নেওয়ার ফর্ম নেই; subjectteacher → শুধু নাম ও ক্লাস।

## ১০. ছাড় ও আপডেটার
1. principal দিয়ে ছাড় দিন (কারণ ছাড়া হবে না)।
2. super admin → Update: বর্তমান ভার্সন `v0.1.2`। একই জিপ আবার আপলোড করলে "not newer" বলবে।

## যা এখনো নেই
শিক্ষার্থী/অভিভাবক পোর্টাল, মার্ক এন্ট্রি, মার্কশিট/অ্যাডমিট কার্ড PDF, রেজাল্ট প্রকাশ, বেতন (পেরোল), রুটিন, CSV ইমপোর্ট, SMS, ভুল ইনভয়েস void।
