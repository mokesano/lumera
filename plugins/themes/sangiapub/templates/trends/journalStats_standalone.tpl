{**
 * @file template/trends/journalStats_standalone.tpl
 * 
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2018-2026 Rochmady and Wizdam Team
 * Distributed under the GNU GPL v3.
 *
 * [WIZDAM] - Tampilan Statistik Level Jurnal
 *}
{strip}
    {assign var="pageTitleTranslated" value="Journal Analytics"}
    {include file="common/header.tpl"}
{/strip}

<div class="wizdam-journal-dashboard">
    <h2>{$currentJournalTitle|escape} Analytics</h2>
    <p class="last-updated"><small>Last updated: {$lastUpdated}</small></p>

    <div class="stats-grid">
        <div class="stats-card highlight">
            <h3>Total Views</h3>
            <div class="metric-display">
                <span class="metric-number">{$journalTotalViews|metric_number}</span>
                <span class="metric-suffix">{$journalTotalViews|metric_suffix}</span>
            </div>
        </div>

        <div class="stats-card highlight">
            <h3>Total Downloads</h3>
            <div class="metric-display">
                <span class="metric-number">{$journalTotalDownloads|metric_number}</span>
                <span class="metric-suffix">{$journalTotalDownloads|metric_suffix}</span>
            </div>
        </div>
        
        <div class="stats-card editorial">
            <h3>Acceptance Rate</h3>
            <div class="metric-display">
                <span class="metric-number">{$acceptRate}</span>
                <span class="metric-suffix">%</span>
            </div>
        </div>

        <div class="stats-card editorial">
            <h3>Median Review Time</h3>
            <div class="metric-display">
                <span class="metric-number">{$daysPerReview}</span>
                <span class="metric-suffix">Days</span>
            </div>
        </div>
        
        <div class="stats-card editorial">
            <h3>Time to Publication</h3>
            <div class="metric-display">
                <span class="metric-number">{$daysToPublication}</span>
                <span class="metric-suffix">Days</span>
            </div>
        </div>
    </div>
</div>

{include file="common/footer.tpl"}