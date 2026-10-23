<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Stable row-error codes (documentation/05-reference-data-import.md §3).
 */
enum ImportErrorType: string
{
    use EnumHelpers;

    case MissingRequired = 'MISSING_REQUIRED';
    case InvalidNid = 'INVALID_NID';
    case InvalidGender = 'INVALID_GENDER';
    case InvalidDecimal = 'INVALID_DECIMAL';
    case InvalidPhone = 'INVALID_PHONE';
    case InvalidDate = 'INVALID_DATE';
    case InvalidValue = 'INVALID_VALUE';
    case InvalidCode = 'INVALID_CODE';
    case UnknownAdd = 'UNKNOWN_ADD';
    case UnknownDistrict = 'UNKNOWN_DISTRICT';
    case UnknownEpa = 'UNKNOWN_EPA';
    case UnknownConstituency = 'UNKNOWN_CONSTITUENCY';
    case UnknownSection = 'UNKNOWN_SECTION';
    case UnknownVillage = 'UNKNOWN_VILLAGE';
    case UnknownOrganisation = 'UNKNOWN_ORGANISATION';
    case ConstituencyDistrictMismatch = 'CONSTITUENCY_DISTRICT_MISMATCH';
    case ParentMismatch = 'PARENT_MISMATCH';
    case AmbiguousSectionEpa = 'AMBIGUOUS_SECTION_EPA';
    case CodeConflict = 'CODE_CONFLICT';
    case DuplicateInFile = 'DUPLICATE_IN_FILE';
    case NidExistsOtherOrg = 'NID_EXISTS_OTHER_ORG';
    case DuplicateName = 'DUPLICATE_NAME';
    case SharedPhone = 'SHARED_PHONE';
    case OutOfScope = 'OUT_OF_SCOPE';
    case UnknownFarmer = 'UNKNOWN_FARMER';
    case InvalidTemplate = 'INVALID_TEMPLATE';
    case HashConflict = 'HASH_CONFLICT';
    case Exception = 'EXCEPTION';

    public function label(): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $this->value)));
    }
}
