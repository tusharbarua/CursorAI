@if(!empty($environmentalImpact))
    <div class="environmental-section">
        <div class="environmental-header">
            <div class="environmental-title">Environmental Impact &amp; Sustainability Benefits</div>
            <div class="environmental-subtitle">Estimated annual environmental contribution of your solar energy system</div>
            <div class="environmental-system-badge">
                System size: <strong>{{ number_format($environmentalImpact['system_size_kwp'], 2) }} kWp</strong>
            </div>
        </div>

        <table class="impact-grid" width="100%" cellspacing="0" cellpadding="0">
            <tr>
                <td width="50%" class="impact-cell">
                    <div class="impact-card impact-card--energy">
                        <table class="impact-icon-table" align="center" cellspacing="0" cellpadding="0">
                            <tr>
                                <td class="impact-icon impact-icon--energy">
                                    <span class="impact-icon-glyph">&#x26A1;</span>
                                </td>
                            </tr>
                        </table>
                        <div class="impact-value">{{ number_format($environmentalImpact['annual_generation_kwh']) }}</div>
                        <div class="impact-unit">kWh/year</div>
                        <div class="impact-label">Estimated Green Energy Generation Per Year</div>
                    </div>
                </td>
                <td width="50%" class="impact-cell">
                    <div class="impact-card impact-card--co2">
                        <table class="impact-icon-table" align="center" cellspacing="0" cellpadding="0">
                            <tr>
                                <td class="impact-icon impact-icon--co2">
                                    <span class="impact-icon-glyph">CO&#8322;</span>
                                </td>
                            </tr>
                        </table>
                        <div class="impact-value">{{ number_format($environmentalImpact['co2_offset_kg']) }}</div>
                        <div class="impact-unit">kg CO&#8322;/year</div>
                        <div class="impact-secondary">{{ number_format($environmentalImpact['co2_offset_ton'], 2) }} Ton CO&#8322;/year</div>
                        <div class="impact-label">Estimated CO&#8322; Emission Reduction</div>
                    </div>
                </td>
            </tr>
            <tr>
                <td width="50%" class="impact-cell">
                    <div class="impact-card impact-card--trees">
                        <table class="impact-icon-table" align="center" cellspacing="0" cellpadding="0">
                            <tr>
                                <td class="impact-icon impact-icon--trees">
                                    <span class="impact-icon-glyph">&#x2667;</span>
                                </td>
                            </tr>
                        </table>
                        <div class="impact-value">{{ number_format($environmentalImpact['trees_equivalent']) }}</div>
                        <div class="impact-unit">trees</div>
                        <div class="impact-label">Equivalent Trees Planted</div>
                    </div>
                </td>
                <td width="50%" class="impact-cell">
                    <div class="impact-card impact-card--flights">
                        <table class="impact-icon-table" align="center" cellspacing="0" cellpadding="0">
                            <tr>
                                <td class="impact-icon impact-icon--flights">
                                    <span class="impact-icon-glyph">&#9992;</span>
                                </td>
                            </tr>
                        </table>
                        <div class="impact-value">{{ number_format($environmentalImpact['flights_avoided'], 1) }}</div>
                        <div class="impact-unit">flights/year</div>
                        <div class="impact-label">Equivalent Long-Haul Flights Avoided Per Year</div>
                    </div>
                </td>
            </tr>
        </table>

        <p class="environmental-disclaimer">
            Environmental impact calculations are estimated values based on average solar irradiation and international carbon offset conversion factors. Actual performance may vary depending on site conditions and system operation.
        </p>
    </div>
@endif
