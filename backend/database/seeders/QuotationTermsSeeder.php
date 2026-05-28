<?php

namespace Database\Seeders;

use App\Modules\Sales\Models\QuotationTerm;
use App\Modules\Sales\Models\QuotationTermClause;
use Illuminate\Database\Seeder;

class QuotationTermsSeeder extends Seeder
{
    public function run(): void
    {
        $orgId = app('current_organization_id');

        $terms = QuotationTerm::create([
            'organization_id' => $orgId,
            'name' => 'Standard Solar EPC Terms',
            'category' => 'solar_epc',
            'is_default' => true,
            'is_active' => true,
            'include_in_pdf' => true,
            'intro' => 'The following terms and conditions apply to this solar EPC quotation. By accepting this proposal, the client agrees to the terms outlined below.',
        ]);

        $clauses = [
            [
                'title' => 'Payment Terms',
                'content' => '50% of the total contract value shall be paid as advance upon acceptance of this quotation. 40% shall be payable before delivery of major equipment (panels, inverters). The remaining 10% shall be due upon successful commissioning, net metering approval (if applicable), and project handover.',
            ],
            [
                'title' => 'Delivery & Installation Timeline',
                'content' => 'Material delivery shall commence within 7-14 working days of receiving the advance payment, subject to stock availability. Installation shall be completed within 15-30 working days from material delivery, depending on system size and site conditions.',
            ],
            [
                'title' => 'Scope of Work',
                'content' => 'The quoted price includes supply, delivery, installation, testing, and commissioning of all listed equipment. Civil works, structural reinforcement beyond standard mounting, and grid upgrade costs by BPDB/PDB are excluded unless explicitly stated in the line items.',
            ],
            [
                'title' => 'Warranty & After-Sales Support',
                'content' => 'Solar modules carry manufacturer warranty as per datasheet (typically 12 years product, 25 years linear performance). Inverters carry 5-10 year manufacturer warranty. Alektra Renewable provides 2 years comprehensive workmanship warranty covering installation defects. AMC packages available upon request.',
            ],
            [
                'title' => 'Net Metering & Regulatory Compliance',
                'content' => 'For on-grid systems, Alektra Renewable will assist with net metering application preparation and submission to BPDB/SREDA as per SRO guidelines. Government fees, meter charges, and approval timelines are subject to utility authority processing. Client shall provide necessary property documents and NOC where required.',
            ],
            [
                'title' => 'Client Responsibilities',
                'content' => 'Client shall provide safe access to the installation site, adequate roof/ground space, water and electricity for installation work, and secure storage for delivered materials. Any hidden structural issues discovered during installation may incur additional charges after mutual agreement.',
            ],
            [
                'title' => 'VAT & Taxation',
                'content' => 'All prices are quoted in Bangladeshi Taka (BDT). VAT at prevailing government rate (currently 15%) is applied as indicated in the quotation. Client shall provide valid TIN/BIN if VAT invoice is required. Advance Income Tax (AIT) provisions apply as per NBR regulations.',
            ],
            [
                'title' => 'Force Majeure',
                'content' => 'Neither party shall be liable for delays caused by events beyond reasonable control including natural disasters, government policy changes, import restrictions, pandemic-related disruptions, or utility grid unavailability. Timelines shall be extended accordingly with written notice.',
            ],
            [
                'title' => 'Cancellation & Refund Policy',
                'content' => 'If the client cancels after advance payment, costs for procured materials and mobilization shall be deducted from the refund. Custom-ordered or imported items already purchased are non-refundable. Cancellation must be submitted in writing.',
            ],
            [
                'title' => 'Performance & Generation Disclaimer',
                'content' => 'Estimated energy generation figures are based on standard solar irradiance data for the project location and are indicative only. Actual generation depends on weather, shading, maintenance, grid availability, and system losses. Alektra Renewable does not guarantee specific kWh output.',
            ],
            [
                'title' => 'Dispute Resolution',
                'content' => 'Any disputes arising from this quotation shall first be resolved through mutual negotiation. If unresolved within 30 days, the matter shall be referred to arbitration under the Arbitration Act of Bangladesh, with jurisdiction in Dhaka courts.',
            ],
            [
                'title' => 'Validity of Quotation',
                'content' => 'This quotation is valid for {{VALIDITY_DAYS}} days from the date of issue unless otherwise stated. Alektra Renewable reserves the right to revise pricing if there are significant changes in equipment costs, exchange rates, or government tax policies after quotation date.',
            ],
        ];

        foreach ($clauses as $index => $clause) {
            QuotationTermClause::create([
                'organization_id' => $orgId,
                'quotation_terms_id' => $terms->id,
                'title' => $clause['title'],
                'content' => $clause['content'],
                'sort_order' => $index,
                'is_enabled' => true,
            ]);
        }
    }
}
