<?php

namespace Database\Seeders;

use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Draft legal pages (English and Bangla). They are created unpublished with
 * bracketed placeholders and must be reviewed by a lawyer before an admin
 * publishes them in Filament. Existing pages are never overwritten.
 */
class LegalPagesSeeder extends Seeder
{
    private const REVIEW_NOTE = "> **Draft template.** Replace every [bracketed placeholder] and have a Bangladeshi lawyer review this page before publishing.\n\n";

    private const REVIEW_NOTE_BN = "> **খসড়া টেমপ্লেট।** প্রকাশের আগে প্রতিটি [বন্ধনীর তথ্য] পূরণ করুন এবং একজন আইনজীবী দিয়ে যাচাই করিয়ে নিন।\n\n";

    public function run(): void
    {
        foreach ($this->pages() as $slug => $page) {
            Page::firstOrCreate(['slug' => $slug], [
                'title' => $page['title'],
                'title_bn' => $page['title_bn'],
                'body' => self::REVIEW_NOTE.$page['body'],
                'body_bn' => self::REVIEW_NOTE_BN.$page['body_bn'],
                'is_published' => false,
            ]);
        }
    }

    /**
     * @return array<string, array{title: string, title_bn: string, body: string, body_bn: string}>
     */
    private function pages(): array
    {
        return [
            'terms' => [
                'title' => 'Terms of use',
                'title_bn' => 'ব্যবহারের শর্তাবলি',
                'body' => <<<'MD'
                ## 1. Who we are
                This website is operated by [Company legal name], trade licence no. [Trade licence no.], BIN [BIN], [Registered address], Bangladesh ("we"). We sell tickets on behalf of event organizers. The organizer of each event is responsible for the event itself.

                ## 2. Buying tickets
                - Prices shown include our booking fee and payment processing, so the price you see is the price you pay.
                - Tickets are held for 10 minutes while you check out. If payment is not completed in time, the tickets are released.
                - Organizers may limit how many tickets one buyer can purchase and may require attendee names or ID at the gate.
                - Your order is confirmed only when payment is verified with the payment provider.

                ## 3. Your tickets
                - Each ticket has a unique QR code and barcode. The first valid scan at the gate admits the holder; copies will be refused.
                - You may transfer a ticket through your account where the organizer allows it. Reselling tickets above face value is not allowed.
                - Keep your ticket private. We are not responsible for entry refused because someone else used your code.

                ## 4. Refunds
                Refunds follow our [Refund policy](/pages/refund-policy).

                ## 5. Acceptable use
                Do not use bots, scripts or multiple accounts to buy tickets, bypass purchase limits or queues, or disrupt the service. We may cancel orders that break these rules.

                ## 6. Liability
                We are responsible for selling and delivering your ticket. The organizer is responsible for the event, its content, safety and any changes. Nothing in these terms limits your rights under the Consumer Rights Protection Act 2009.

                ## 7. Changes and contact
                We may update these terms; the version on this page applies to new orders. Questions: [Support email], [Support phone].

                Governing law: the laws of Bangladesh. Courts of [City] have jurisdiction.

                Last updated: [Date]
                MD,
                'body_bn' => <<<'MD'
                ## ১. আমরা কারা
                এই ওয়েবসাইট পরিচালনা করে [প্রতিষ্ঠানের আইনি নাম], ট্রেড লাইসেন্স নং [ট্রেড লাইসেন্স নং], বিআইএন [বিআইএন], [নিবন্ধিত ঠিকানা], বাংলাদেশ ("আমরা")। আমরা আয়োজকদের পক্ষে টিকিট বিক্রি করি। প্রতিটি ইভেন্টের দায়িত্ব সেই ইভেন্টের আয়োজকের।

                ## ২. টিকিট কেনা
                - দেখানো দামে আমাদের বুকিং ফি ও পেমেন্ট চার্জ যুক্ত থাকে, তাই যে দাম দেখেন সেটাই পরিশোধ করবেন।
                - চেকআউটের সময় টিকিট ১০ মিনিটের জন্য রাখা থাকে। সময়ের মধ্যে পেমেন্ট না হলে টিকিট ছেড়ে দেওয়া হয়।
                - আয়োজক একজন ক্রেতা কতটি টিকিট কিনতে পারবেন তা সীমিত করতে পারেন এবং গেটে নাম বা পরিচয়পত্র চাইতে পারেন।
                - পেমেন্ট প্রদানকারীর কাছে যাচাই হওয়ার পরেই আপনার অর্ডার নিশ্চিত হয়।

                ## ৩. আপনার টিকিট
                - প্রতিটি টিকিটে আলাদা QR কোড ও বারকোড থাকে। গেটে প্রথম বৈধ স্ক্যানেই প্রবেশ; কপি গ্রহণ করা হবে না।
                - আয়োজক অনুমতি দিলে আপনার অ্যাকাউন্ট থেকে টিকিট হস্তান্তর করতে পারবেন। মূল দামের বেশিতে টিকিট পুনরায় বিক্রি নিষিদ্ধ।
                - টিকিট গোপন রাখুন। অন্য কেউ আপনার কোড ব্যবহার করলে প্রবেশ না পাওয়ার দায় আমাদের নয়।

                ## ৪. রিফান্ড
                রিফান্ড আমাদের [রিফান্ড নীতি](/pages/refund-policy) অনুযায়ী হয়।

                ## ৫. গ্রহণযোগ্য ব্যবহার
                টিকিট কিনতে, কেনার সীমা বা সারি এড়াতে বা সেবা ব্যাহত করতে বট, স্ক্রিপ্ট বা একাধিক অ্যাকাউন্ট ব্যবহার করবেন না। এই নিয়ম ভাঙলে আমরা অর্ডার বাতিল করতে পারি।

                ## ৬. দায়
                টিকিট বিক্রি ও পৌঁছে দেওয়ার দায়িত্ব আমাদের। ইভেন্ট, এর বিষয়বস্তু, নিরাপত্তা ও যেকোনো পরিবর্তনের দায়িত্ব আয়োজকের। এই শর্তাবলি ভোক্তা-অধিকার সংরক্ষণ আইন ২০০৯-এর অধীনে আপনার অধিকার সীমিত করে না।

                ## ৭. পরিবর্তন ও যোগাযোগ
                আমরা এই শর্তাবলি হালনাগাদ করতে পারি; নতুন অর্ডারে এই পাতার সংস্করণ প্রযোজ্য। প্রশ্ন: [সাপোর্ট ইমেইল], [সাপোর্ট ফোন]।

                প্রযোজ্য আইন: বাংলাদেশের আইন। [শহর]-এর আদালতের এখতিয়ার থাকবে।

                সর্বশেষ হালনাগাদ: [তারিখ]
                MD,
            ],
            'privacy' => [
                'title' => 'Privacy policy',
                'title_bn' => 'গোপনীয়তা নীতি',
                'body' => <<<'MD'
                ## What we collect
                - **When you buy:** name, mobile number, email, attendee names and answers the organizer asks for.
                - **Payments:** handled by bKash, EPS or Stripe on their own pages. We never see or store your card or wallet PIN; we keep the transaction reference and status.
                - **Organizers:** business details, trade licence, TIN/BIN and payout account, used for verification and payouts. Tax numbers and payout details are stored encrypted.
                - **Technical:** IP address and device information for security, fraud prevention and rate limiting.

                ## How we use it
                To deliver tickets (email and SMS), check you in at the gate, handle refunds and transfers, prevent fraud and ticket touting, meet legal and tax obligations, and send messages from the organizer about the event you booked.

                ## Who we share it with
                - The **organizer** of the event you booked receives your name, contact details and attendee information to run the event.
                - **Service providers** that work for us: payment providers, our email provider ([Email provider]), SMS provider ([SMS provider]), hosting ([Hosting provider]) and error monitoring ([Monitoring provider]).
                - **Authorities** when the law requires it.
                We do not sell your personal data.

                ## Analytics and cookies
                We use only the cookies needed to keep you signed in and secure. Our analytics, if enabled, are privacy-friendly and do not use cookies or track you across sites.

                ## How long we keep it
                Order and payment records: [N] years for tax and accounting. Account data: until you ask us to delete your account. Security logs: [N] days.

                ## Your choices
                You can ask to see, correct or delete your data by contacting [Privacy email]. Some records must be kept for legal reasons.

                Data controller: [Company legal name], [Registered address].

                Last updated: [Date]
                MD,
                'body_bn' => <<<'MD'
                ## আমরা কী তথ্য সংগ্রহ করি
                - **কেনার সময়:** নাম, মোবাইল নম্বর, ইমেইল, অংশগ্রহণকারীর নাম এবং আয়োজকের চাওয়া প্রশ্নের উত্তর।
                - **পেমেন্ট:** বিকাশ, ইপিএস বা স্ট্রাইপ নিজেদের পাতায় পেমেন্ট নেয়। আমরা আপনার কার্ড বা ওয়ালেট পিন দেখি না বা সংরক্ষণ করি না; শুধু লেনদেনের রেফারেন্স ও অবস্থা রাখি।
                - **আয়োজক:** যাচাই ও পেআউটের জন্য ব্যবসার তথ্য, ট্রেড লাইসেন্স, টিআইএন/বিআইএন ও পেআউট অ্যাকাউন্ট। কর নম্বর ও পেআউটের তথ্য এনক্রিপ্ট করে রাখা হয়।
                - **প্রযুক্তিগত:** নিরাপত্তা, প্রতারণা রোধ ও রেট লিমিটের জন্য আইপি ঠিকানা ও ডিভাইসের তথ্য।

                ## আমরা কীভাবে ব্যবহার করি
                টিকিট পাঠাতে (ইমেইল ও এসএমএস), গেটে চেক-ইন করতে, রিফান্ড ও হস্তান্তর সম্পন্ন করতে, প্রতারণা ও কালোবাজারি রোধে, আইনি ও কর-সংক্রান্ত দায়িত্ব পালনে এবং আপনার বুক করা ইভেন্ট নিয়ে আয়োজকের বার্তা পাঠাতে।

                ## কার সাথে শেয়ার করি
                - আপনার বুক করা ইভেন্টের **আয়োজক** ইভেন্ট পরিচালনার জন্য আপনার নাম, যোগাযোগ ও অংশগ্রহণকারীর তথ্য পান।
                - আমাদের হয়ে কাজ করা **সেবা প্রদানকারী:** পেমেন্ট প্রদানকারী, ইমেইল ([ইমেইল প্রদানকারী]), এসএমএস ([এসএমএস প্রদানকারী]), হোস্টিং ([হোস্টিং প্রদানকারী]) ও ত্রুটি পর্যবেক্ষণ ([পর্যবেক্ষণ সেবা])।
                - আইন অনুযায়ী প্রয়োজন হলে **কর্তৃপক্ষ**।
                আমরা আপনার ব্যক্তিগত তথ্য বিক্রি করি না।

                ## অ্যানালিটিক্স ও কুকি
                আপনাকে সাইন-ইন ও নিরাপদ রাখতে যে কুকি দরকার শুধু সেগুলোই ব্যবহার করি। অ্যানালিটিক্স চালু থাকলে তা গোপনীয়তা-বান্ধব, কুকি ব্যবহার করে না এবং বিভিন্ন সাইটে আপনাকে অনুসরণ করে না।

                ## কতদিন রাখি
                অর্ডার ও পেমেন্টের রেকর্ড: কর ও হিসাবের জন্য [N] বছর। অ্যাকাউন্টের তথ্য: আপনি মুছতে বলা পর্যন্ত। নিরাপত্তা লগ: [N] দিন।

                ## আপনার অধিকার
                [গোপনীয়তা ইমেইল]-এ যোগাযোগ করে আপনার তথ্য দেখতে, সংশোধন করতে বা মুছতে বলতে পারেন। কিছু রেকর্ড আইনগত কারণে রাখতে হয়।

                তথ্য নিয়ন্ত্রক: [প্রতিষ্ঠানের আইনি নাম], [নিবন্ধিত ঠিকানা]।

                সর্বশেষ হালনাগাদ: [তারিখ]
                MD,
            ],
            'refund-policy' => [
                'title' => 'Refund policy',
                'title_bn' => 'রিফান্ড নীতি',
                'body' => <<<'MD'
                ## If the organizer cancels the event
                You get a **full refund, including our booking fee and payment processing**, automatically, to the payment method you used. You do not need to ask.

                ## If the event is postponed or materially changed
                Your ticket stays valid for the new date. If you cannot attend, you can ask the organizer for a refund within [N] days of the announcement.

                ## If you cannot attend
                Each organizer sets whether tickets can be refunded. Where refunds are offered, the ticket price is refunded; the booking fee is not, unless the organizer chooses to include it. You can also transfer your ticket to someone else where the organizer allows it.

                ## How refunds are paid
                - Always to the original payment method (bKash, EPS or card).
                - We start the refund within [N] working days; your bank or wallet may take [N] more working days to show it.
                - Refunded tickets are cancelled and can no longer be scanned.

                ## Contact
                Email [Support email] or call [Support phone] with your order reference. Nothing in this policy limits your rights under the Consumer Rights Protection Act 2009.

                Last updated: [Date]
                MD,
                'body_bn' => <<<'MD'
                ## আয়োজক ইভেন্ট বাতিল করলে
                আপনি **বুকিং ফি ও পেমেন্ট চার্জসহ পূর্ণ রিফান্ড** স্বয়ংক্রিয়ভাবে, যে মাধ্যমে পরিশোধ করেছেন সেখানেই পাবেন। আলাদা করে আবেদন করতে হবে না।

                ## ইভেন্ট পিছিয়ে গেলে বা বড় পরিবর্তন হলে
                নতুন তারিখে আপনার টিকিট বৈধ থাকবে। আসতে না পারলে ঘোষণার [N] দিনের মধ্যে আয়োজকের কাছে রিফান্ড চাইতে পারবেন।

                ## আপনি আসতে না পারলে
                টিকিট রিফান্ডযোগ্য কি না তা প্রতিটি আয়োজক ঠিক করেন। রিফান্ড দেওয়া হলে টিকিটের দাম ফেরত দেওয়া হয়; আয়োজক না চাইলে বুকিং ফি ফেরত দেওয়া হয় না। আয়োজক অনুমতি দিলে টিকিট অন্য কাউকে হস্তান্তরও করতে পারবেন।

                ## রিফান্ড কীভাবে দেওয়া হয়
                - সবসময় মূল পেমেন্ট মাধ্যমে (বিকাশ, ইপিএস বা কার্ড)।
                - আমরা [N] কর্মদিবসের মধ্যে রিফান্ড শুরু করি; আপনার ব্যাংক বা ওয়ালেটে দেখাতে আরও [N] কর্মদিবস লাগতে পারে।
                - রিফান্ড হওয়া টিকিট বাতিল হয়ে যায় এবং আর স্ক্যান করা যায় না।

                ## যোগাযোগ
                অর্ডার রেফারেন্সসহ [সাপোর্ট ইমেইল]-এ ইমেইল করুন বা [সাপোর্ট ফোন]-এ কল করুন। এই নীতি ভোক্তা-অধিকার সংরক্ষণ আইন ২০০৯-এর অধীনে আপনার অধিকার সীমিত করে না।

                সর্বশেষ হালনাগাদ: [তারিখ]
                MD,
            ],
            'organizer-agreement' => [
                'title' => 'Organizer agreement',
                'title_bn' => 'আয়োজক চুক্তি',
                'body' => <<<'MD'
                This agreement is between [Company legal name] ("we") and the organization that creates an organizer account ("you").

                ## 1. Verification
                You provide accurate business details, a valid trade licence, TIN/BIN where applicable and a payout account in your organization's name. We may pause sales or payouts until verification is complete.

                ## 2. Fees
                - Fees follow the plan shown on our [Pricing page](/pricing) at the time you publish an event. The fee rules are frozen on each event and each order, so later price changes do not affect them.
                - You choose per event whether buyers pay the booking fee or you absorb it.
                - VAT at the applicable rate (currently [15]%) is charged on our fees and add-ons.
                - Free events carry no commission.

                ## 3. Payouts
                Ticket revenue minus fees, VAT, add-ons and refunds is paid to your payout account on your plan's schedule (for example T+[N] working days after the event). We may hold a reserve for events with high refund risk. Each payout comes with a statement.

                ## 4. Your responsibilities
                You are responsible for running the event as advertised, its safety, permits, venue and content, and for answering attendees' questions. Event information and prices you publish must be accurate.

                ## 5. Cancellations and refunds
                If you cancel an event, all buyers are refunded in full, including our fees, and the amounts are deducted from your balance. You agree to our [Refund policy](/pages/refund-policy) as a minimum standard for buyers.

                ## 6. Attendee data
                You may use attendee data only to run and communicate about your event, and must protect it under applicable law. You must not sell it.

                ## 7. Termination
                Either party may end this agreement with [N] days' notice. Events already on sale continue under these terms until settled.

                Governing law: the laws of Bangladesh. Courts of [City] have jurisdiction.

                Last updated: [Date]
                MD,
                'body_bn' => <<<'MD'
                এই চুক্তি [প্রতিষ্ঠানের আইনি নাম] ("আমরা") এবং আয়োজক অ্যাকাউন্ট খোলা প্রতিষ্ঠানের ("আপনি") মধ্যে।

                ## ১. যাচাই
                আপনি সঠিক ব্যবসায়িক তথ্য, বৈধ ট্রেড লাইসেন্স, প্রযোজ্য ক্ষেত্রে টিআইএন/বিআইএন এবং প্রতিষ্ঠানের নামে একটি পেআউট অ্যাকাউন্ট দেবেন। যাচাই শেষ না হওয়া পর্যন্ত আমরা বিক্রি বা পেআউট স্থগিত রাখতে পারি।

                ## ২. ফি
                - ইভেন্ট প্রকাশের সময় আমাদের [মূল্য তালিকা](/pricing)-য় দেখানো প্ল্যান অনুযায়ী ফি প্রযোজ্য। প্রতিটি ইভেন্ট ও অর্ডারে ফি-র নিয়ম স্থির থাকে, তাই পরে দাম বদলালেও তাতে প্রভাব পড়ে না।
                - প্রতিটি ইভেন্টে বুকিং ফি ক্রেতা দেবেন নাকি আপনি বহন করবেন, তা আপনি ঠিক করেন।
                - আমাদের ফি ও অ্যাড-অনের ওপর প্রযোজ্য হারে (বর্তমানে [১৫]%) ভ্যাট প্রযোজ্য।
                - ফ্রি ইভেন্টে কোনো কমিশন নেই।

                ## ৩. পেআউট
                টিকিট বিক্রির আয় থেকে ফি, ভ্যাট, অ্যাড-অন ও রিফান্ড বাদ দিয়ে আপনার প্ল্যানের সময়সূচি অনুযায়ী (যেমন ইভেন্টের পর T+[N] কর্মদিবস) পেআউট অ্যাকাউন্টে পাঠানো হয়। উচ্চ রিফান্ড-ঝুঁকির ইভেন্টে আমরা কিছু অর্থ সংরক্ষিত রাখতে পারি। প্রতিটি পেআউটের সাথে একটি বিবরণী দেওয়া হয়।

                ## ৪. আপনার দায়িত্ব
                বিজ্ঞাপিত অনুযায়ী ইভেন্ট পরিচালনা, নিরাপত্তা, অনুমতি, ভেন্যু ও বিষয়বস্তুর দায়িত্ব এবং অংশগ্রহণকারীদের প্রশ্নের উত্তর দেওয়ার দায়িত্ব আপনার। প্রকাশিত ইভেন্টের তথ্য ও দাম সঠিক হতে হবে।

                ## ৫. বাতিল ও রিফান্ড
                ইভেন্ট বাতিল করলে সব ক্রেতাকে আমাদের ফিসহ পূর্ণ রিফান্ড দেওয়া হবে এবং সেই অর্থ আপনার ব্যালান্স থেকে কাটা হবে। ক্রেতাদের জন্য ন্যূনতম মান হিসেবে আপনি আমাদের [রিফান্ড নীতি](/pages/refund-policy) মেনে নিচ্ছেন।

                ## ৬. অংশগ্রহণকারীর তথ্য
                অংশগ্রহণকারীর তথ্য শুধু আপনার ইভেন্ট পরিচালনা ও এ বিষয়ে যোগাযোগে ব্যবহার করবেন এবং প্রযোজ্য আইন অনুযায়ী সুরক্ষিত রাখবেন। এই তথ্য বিক্রি করা যাবে না।

                ## ৭. চুক্তির সমাপ্তি
                যেকোনো পক্ষ [N] দিনের নোটিশে এই চুক্তি শেষ করতে পারে। ইতোমধ্যে বিক্রিতে থাকা ইভেন্ট নিষ্পত্তি না হওয়া পর্যন্ত এই শর্তে চলবে।

                প্রযোজ্য আইন: বাংলাদেশের আইন। [শহর]-এর আদালতের এখতিয়ার থাকবে।

                সর্বশেষ হালনাগাদ: [তারিখ]
                MD,
            ],
        ];
    }
}
