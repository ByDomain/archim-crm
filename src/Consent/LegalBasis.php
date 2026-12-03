<?php

declare(strict_types=1);

namespace ArchIM\Crm\Consent;

/** The legal basis of processing the person's data for the purpose (GDPR, article 6(1)). */
enum LegalBasis: string
{
    case CONSENT = 'consent';
    case CONTRACT = 'contract';
    case LEGAL_OBLIGATION = 'legal_obligation';
    case VITAL_INTERESTS = 'vital_interests';
    case PUBLIC_TASK = 'public_task';
    case LEGITIMATE_INTERESTS = 'legitimate_interests';
}
