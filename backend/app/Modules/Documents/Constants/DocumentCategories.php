<?php

namespace App\Modules\Documents\Constants;

class DocumentCategories
{
    public const QUOTATION = 'quotation';

    public const PROPOSAL = 'proposal';

    public const AGREEMENT = 'agreement';

    public const BOQ = 'boq';

    public const SLD = 'sld';

    public const ELECTRICAL_DRAWINGS = 'electrical_drawings';

    public const STRUCTURAL_DRAWINGS = 'structural_drawings';

    public const LOAD_CALCULATION = 'load_calculation';

    public const DATASHEETS = 'datasheets';

    public const UTILITY_BILL = 'utility_bill';

    public const NID_TRADE_LICENSE = 'nid_trade_license';

    public const NET_METERING = 'net_metering';

    public const COMPLETION_REPORT = 'completion_report';

    public const COMMISSIONING_REPORT = 'commissioning_report';

    public const WARRANTY = 'warranty';

    public const SITE_PHOTOS = 'site_photos';

    public const DRONE_INSPECTION = 'drone_inspection';

    public const THERMAL_INSPECTION = 'thermal_inspection';

    public const SAFETY_CHECKLIST = 'safety_checklist';

    public const MATERIAL_DELIVERY = 'material_delivery';

    public const INVOICE_COPY = 'invoice_copy';

    public const PAYMENT_RECEIPT = 'payment_receipt';

    public const NET_METERING_UTILITY_BILL = 'net_metering_utility_bill';

    public const NET_METERING_NID_COPY = 'net_metering_nid_copy';

    public const NET_METERING_APPLICATION_FORM = 'net_metering_application_form';

    public const NET_METERING_SLD = 'net_metering_sld';

    public const NET_METERING_AGREEMENT = 'net_metering_agreement';

    public const NET_METERING_TEST_REPORT = 'net_metering_test_report';

    public const NET_METERING_COMPLETION_CERTIFICATE = 'net_metering_completion_certificate';

    public const NET_METERING_INSPECTION_APPROVAL = 'net_metering_inspection_approval';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::QUOTATION => 'Quotation',
            self::PROPOSAL => 'Proposal',
            self::AGREEMENT => 'Agreement',
            self::BOQ => 'BOQ',
            self::SLD => 'SLD',
            self::ELECTRICAL_DRAWINGS => 'Electrical Drawings',
            self::STRUCTURAL_DRAWINGS => 'Structural Drawings',
            self::LOAD_CALCULATION => 'Load Calculation',
            self::DATASHEETS => 'Datasheets',
            self::UTILITY_BILL => 'Utility Bill',
            self::NID_TRADE_LICENSE => 'NID / Trade License',
            self::NET_METERING => 'Net Metering Documents',
            self::COMPLETION_REPORT => 'Completion Report',
            self::COMMISSIONING_REPORT => 'Commissioning Report',
            self::WARRANTY => 'Warranty Documents',
            self::SITE_PHOTOS => 'Site Photos',
            self::DRONE_INSPECTION => 'Drone Inspection',
            self::THERMAL_INSPECTION => 'Thermal Inspection',
            self::SAFETY_CHECKLIST => 'Safety Checklist',
            self::MATERIAL_DELIVERY => 'Material Delivery Documents',
            self::INVOICE_COPY => 'Invoice Copies',
            self::PAYMENT_RECEIPT => 'Payment Receipts',
            self::NET_METERING_UTILITY_BILL => 'Net Metering — Utility Bill',
            self::NET_METERING_NID_COPY => 'Net Metering — NID Copy',
            self::NET_METERING_APPLICATION_FORM => 'Net Metering — Application Form',
            self::NET_METERING_SLD => 'Net Metering — SLD',
            self::NET_METERING_AGREEMENT => 'Net Metering — Agreement',
            self::NET_METERING_TEST_REPORT => 'Net Metering — Test Report',
            self::NET_METERING_COMPLETION_CERTIFICATE => 'Net Metering — Completion Certificate',
            self::NET_METERING_INSPECTION_APPROVAL => 'Net Metering — Inspection Approval',
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::labels());
    }

    public static function isNetMeteringCategory(string $category): bool
    {
        return str_starts_with($category, 'net_metering_');
    }

    /** @return array<string, string> category => checklist item_code */
    public static function netMeteringChecklistMap(): array
    {
        return [
            self::NET_METERING_UTILITY_BILL => 'utility_bill',
            self::NET_METERING_NID_COPY => 'nid_copy',
            self::NET_METERING_APPLICATION_FORM => 'application_form',
            self::NET_METERING_SLD => 'sld',
            self::NET_METERING_AGREEMENT => 'agreement',
            self::NET_METERING_TEST_REPORT => 'test_report',
            self::NET_METERING_COMPLETION_CERTIFICATE => 'completion_certificate',
            self::NET_METERING_INSPECTION_APPROVAL => 'inspection_approval',
        ];
    }

    public static function checklistItemForCategory(string $category): ?string
    {
        return self::netMeteringChecklistMap()[$category] ?? null;
    }

    /** @return list<string> */
    public static function engineeringCategories(): array
    {
        return [
            self::SLD,
            self::ELECTRICAL_DRAWINGS,
            self::STRUCTURAL_DRAWINGS,
            self::LOAD_CALCULATION,
            self::BOQ,
        ];
    }

    /** @return array<string, list<string>> */
    public static function bundleCategories(): array
    {
        return [
            'handover' => [
                self::COMPLETION_REPORT,
                self::COMMISSIONING_REPORT,
                self::WARRANTY,
                self::AGREEMENT,
                self::PAYMENT_RECEIPT,
            ],
            'net_metering' => array_keys(self::netMeteringChecklistMap()),
            'engineering' => self::engineeringCategories(),
            'warranty' => [self::WARRANTY, self::DATASHEETS],
            'client_delivery' => [
                self::QUOTATION,
                self::PROPOSAL,
                self::AGREEMENT,
                self::INVOICE_COPY,
                self::PAYMENT_RECEIPT,
                self::WARRANTY,
                self::COMPLETION_REPORT,
            ],
        ];
    }
}
