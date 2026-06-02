<?php

namespace Database\Seeders;

use App\Modules\Sales\Models\QuotationTemplate;
use Illuminate\Database\Seeder;

class QuotationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $orgId = app('current_organization_id');

        QuotationTemplate::create([
            'organization_id' => $orgId,
            'name' => 'Alektra Default Solar EPC',
            'is_default' => true,
            'is_active' => true,
            'header_title' => 'Solar EPC Proposal & Quotation',
            'header_text' => 'Premium On-Grid, Off-Grid & Hybrid Solar Solutions — Certified EPC Contractor',
            'office_address' => "Alektra Renewable Ltd.\nHouse 12, Road 5, Dhanmondi, Dhaka-1205, Bangladesh",
            'phone_numbers' => ['+880 1712-345678', '+880 9612-345678'],
            'email' => 'info@alektra.com.bd',
            'website' => 'www.alektra.com.bd',
            'logo_path' => 'quotation-templates/default/alektra-logo.png',
            'social_links' => [
                'facebook' => 'https://facebook.com/alektrarenewable',
                'linkedin' => 'https://linkedin.com/company/alektra-renewable',
            ],
            'footer_thank_you' => 'Thank you for considering Alektra Renewable — Powering a Sustainable Bangladesh',
            'bank_details' => [
                'bank_name' => 'Dutch-Bangla Bank PLC',
                'branch' => 'Dhanmondi Branch, Dhaka',
                'account_name' => 'Alektra Renewable Ltd.',
                'account_number' => '123-4567890123',
                'routing_number' => '090260123',
                'swift_code' => 'DBBLBDDH',
            ],
            'payment_instructions' => '50% advance upon acceptance of quotation, 40% before delivery of materials, 10% upon commissioning and handover. Payment via bank transfer to the account details below.',
            'signature_block' => "For Alektra Renewable Ltd.\n\n_________________________\nAuthorized Signatory\nSales & Business Development",
            'warranty_notes' => 'Solar panels: 25-year linear power warranty. Inverters: 5-10 years manufacturer warranty. Installation workmanship: 2 years comprehensive warranty. Net metering support included for on-grid systems.',
            'disclaimer' => 'This quotation is valid for the period stated above. Prices are subject to change if government VAT/tariff policies change. Alektra Renewable reserves the right to revise pricing if import duties fluctuate significantly.',
            'styling' => [
                'primary_color' => '#059669',
                'secondary_color' => '#1e293b',
                'accent_color' => '#ecfdf5',
                'cover_image_path' => 'quotation-templates/default/proposal-cover.png',
                'prepared_by_name' => 'Fahmida Sharmin',
                'prepared_by_email' => 'contact@alektraepc.com',
                'signature_name' => 'ENGR FAHMIDA SHARMIN',
                'signature_title' => 'Assistant Engineer',
                'verification_url_base' => 'https://erp.alektra.com.bd/verify/quotation',
            ],
        ]);
    }
}
