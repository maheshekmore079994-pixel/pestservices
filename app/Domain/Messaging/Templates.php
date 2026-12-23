<?php

namespace App\Domain\Messaging;

/**
 * Message texts in the three interface languages. Placeholders are {name}.
 * Kept short: a plain SMS segment is 160 Latin characters or 70 for Devanagari.
 */
class Templates
{
    /** @var array<string, array<string, string>> */
    private const BODIES = [
        'appointment.scheduled' => [
            'en' => '{org}: {service} booked at {site} on {date} at {time}. Ref {number}.',
            'hi' => '{org}: {site} पर {service} {date} को {time} बजे तय है। संदर्भ {number}।',
            'mr' => '{org}: {site} येथे {service} {date} रोजी {time} वाजता ठरले आहे. संदर्भ {number}.',
        ],
        'appointment.rescheduled' => [
            'en' => '{org}: your {service} at {site} is now on {date} at {time}. Ref {number}.',
            'hi' => '{org}: {site} पर आपकी {service} अब {date} को {time} बजे होगी। संदर्भ {number}।',
            'mr' => '{org}: {site} येथील तुमची {service} आता {date} रोजी {time} वाजता होईल. संदर्भ {number}.',
        ],
        'appointment.cancelled' => [
            'en' => '{org}: the {service} at {site} on {date} is cancelled. Ref {number}. We will contact you to rebook.',
            'hi' => '{org}: {date} को {site} पर {service} रद्द की गई है। संदर्भ {number}। नई तारीख के लिए हम संपर्क करेंगे।',
            'mr' => '{org}: {date} रोजी {site} येथील {service} रद्द केली आहे. संदर्भ {number}. नवीन तारखेसाठी आम्ही संपर्क करू.',
        ],
        'appointment.en_route' => [
            'en' => '{org}: {technician} is on the way to {site} for {service}. Expected around {time}.',
            'hi' => '{org}: {technician} {service} के लिए {site} की ओर निकल चुके हैं। लगभग {time} बजे पहुँचेंगे।',
            'mr' => '{org}: {technician} {service} साठी {site} कडे निघाले आहेत. अंदाजे {time} वाजता पोहोचतील.',
        ],
        'visit.completed' => [
            'en' => '{org}: service at {site} is complete. View your report: {url}',
            'hi' => '{org}: {site} पर सेवा पूरी हुई। रिपोर्ट देखें: {url}',
            'mr' => '{org}: {site} येथील सेवा पूर्ण झाली. अहवाल पाहा: {url}',
        ],
        'appointment.assigned' => [
            'en' => '{org}: new visit for you: {client}, {site}, {date} {time}. Open My day: {url}',
            'hi' => '{org}: आपके लिए नई विज़िट: {client}, {site}, {date} {time}। My day खोलें: {url}',
            'mr' => '{org}: तुमच्यासाठी नवीन भेट: {client}, {site}, {date} {time}. My day उघडा: {url}',
        ],
        'test' => [
            'en' => '{org}: test message. If you can read this, messaging is set up correctly.',
            'hi' => '{org}: परीक्षण संदेश। यदि आप इसे पढ़ पा रहे हैं तो मैसेजिंग सही से सेट है।',
            'mr' => '{org}: चाचणी संदेश. हे वाचता येत असेल तर मेसेजिंग योग्य प्रकारे सेट झाले आहे.',
        ],
    ];

    /** @param array<string, string|int|float|null> $vars */
    public static function render(string $key, string $locale, array $vars): string
    {
        $bodies = self::BODIES[$key] ?? null;
        if ($bodies === null) {
            throw new \InvalidArgumentException("Unknown message template [{$key}].");
        }
        $body = $bodies[$locale] ?? $bodies['en'];
        $replacements = [];
        foreach ($vars as $name => $value) {
            $replacements['{'.$name.'}'] = trim((string) ($value ?? ''));
        }

        return trim((string) preg_replace('/\s{2,}/', ' ', strtr($body, $replacements)));
    }

    public static function exists(string $key): bool
    {
        return isset(self::BODIES[$key]);
    }
}
