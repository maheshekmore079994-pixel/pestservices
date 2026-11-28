import { usePage } from '@inertiajs/react';

const messages = {
    en: {
        dashboard: 'Operations dashboard',
        dashboardSubtitle:
            'Today’s service, team, and audit picture in one place.',
        activeClients: 'Active clients',
        visitsToday: 'Visits today',
        inProgress: 'In progress',
        exceptions: 'Needs attention',
        upcomingVisits: 'Upcoming visits',
        viewSchedule: 'View schedule',
        noVisits: 'No visits are scheduled in the next seven days.',
        quickActions: 'Quick actions',
        addClient: 'Add client',
        scheduleVisit: 'Schedule visit',
        scanStock: 'Scan stock',
        auditReadiness: 'Audit readiness',
        auditMessage:
            'Every visit will reconcile products, equipment, evidence, and payment.',
        setupRequired:
            'Set up your organization to begin recording real operations.',
    },
    hi: {
        dashboard: 'संचालन डैशबोर्ड',
        dashboardSubtitle: 'आज की सेवाएँ, टीम और ऑडिट स्थिति एक ही जगह।',
        activeClients: 'सक्रिय ग्राहक',
        visitsToday: 'आज की विज़िट',
        inProgress: 'कार्य जारी',
        exceptions: 'ध्यान आवश्यक',
        upcomingVisits: 'आगामी विज़िट',
        viewSchedule: 'शेड्यूल देखें',
        noVisits: 'अगले सात दिनों में कोई विज़िट निर्धारित नहीं है।',
        quickActions: 'त्वरित कार्य',
        addClient: 'ग्राहक जोड़ें',
        scheduleVisit: 'विज़िट तय करें',
        scanStock: 'स्टॉक स्कैन करें',
        auditReadiness: 'ऑडिट तैयारी',
        auditMessage: 'हर विज़िट में उत्पाद, उपकरण, प्रमाण और भुगतान का मिलान होगा।',
        setupRequired: 'वास्तविक संचालन दर्ज करने के लिए अपना संगठन सेट करें।',
    },
    mr: {
        dashboard: 'कामकाज डॅशबोर्ड',
        dashboardSubtitle: 'आजची सेवा, टीम आणि ऑडिट स्थिती एकाच ठिकाणी.',
        activeClients: 'सक्रिय ग्राहक',
        visitsToday: 'आजच्या भेटी',
        inProgress: 'काम सुरू',
        exceptions: 'लक्ष देणे आवश्यक',
        upcomingVisits: 'आगामी भेटी',
        viewSchedule: 'वेळापत्रक पहा',
        noVisits: 'पुढील सात दिवसांत कोणतीही भेट नियोजित नाही.',
        quickActions: 'जलद कृती',
        addClient: 'ग्राहक जोडा',
        scheduleVisit: 'भेट नियोजित करा',
        scanStock: 'साठा स्कॅन करा',
        auditReadiness: 'ऑडिट तयारी',
        auditMessage: 'प्रत्येक भेटीसाठी उत्पादने, उपकरणे, पुरावा आणि देयक जुळवले जाईल.',
        setupRequired: 'प्रत्यक्ष कामकाज नोंदवण्यासाठी संस्था सेट करा.',
    },
} as const;

export type MessageKey = keyof (typeof messages)['en'];

export function useTranslation() {
    const locale = usePage().props.locale;
    const language =
        locale in messages ? (locale as keyof typeof messages) : 'en';

    return {
        locale: language,
        t: (key: MessageKey) => messages[language][key] ?? messages.en[key],
    };
}
