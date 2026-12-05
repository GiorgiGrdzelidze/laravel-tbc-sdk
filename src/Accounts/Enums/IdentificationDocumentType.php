<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Enums;

/**
 * Partner identification document type for cash operations (partnerAccountInfo.docTypeId).
 */
enum IdentificationDocumentType: int
{
    case WithoutPassport = 0;
    case GeorgianCitizenId = 1;
    case GeorgianCitizenPassport = 2;
    case ForeignPassport = 3;
    case PermanentResidencePermitId = 4;
    case SovietUnionPassport = 5;
    case BirthCertificate = 6;
    case RefugeeId = 8;
    case IdpTemporaryDocument = 9;
    case TemporaryGeorgianCitizenId = 10;
    case IdCard = 11;
    case IdCardResidencePermit = 12;
    case GeorgianLivingAbroadId = 13;
    case DiplomaticCard = 14;
    case NeutralId = 15;
    case NeutralTravelDocument = 16;
    case TravelDocument = 17;
    case GeorgianDiplomaticPassport = 18;
    case GeorgianJobPassport = 19;
    case TemporaryIdCard = 20;
    case Unidentified = 21;
    case IdCardTemporaryResidencePermit = 22;
}
