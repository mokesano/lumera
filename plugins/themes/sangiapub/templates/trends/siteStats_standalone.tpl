{**
 * @file template/trends/siteStats_standalone.tpl
 * 
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2018-2026 Rochmady and Wizdam Team
 * Distributed under the GNU GPL v3.
 *
 * [WIZDAM] - Tampilan Statistik Level Site dengan Smarty Modifiers Custom
 *}
{strip}
    {include file="common/header.tpl"}
{/strip}

<div class="wizdam-futuristic-dashboard">
    <div class="dashboard-header">
        <h2>Platform Intelligence</h2>
        <p class="last-updated"><small>Data realtime per: {$lastUpdated}</small></p>
    </div>

    <div class="stats-grid">
        <div class="stats-card">
            <h3>Total Article Views</h3>
            <div class="metric-display">
                <span class="metric-number">{$allTotalViews|metric_number}</span>
                <span class="metric-suffix">{$allTotalViews|metric_suffix}</span>
            </div>
            <span class="raw-data" title="Exact views: {$allTotalViews|number_format}">
                <i class="icon-eye"></i> {$allTotalViews|number_format}
            </span>
        </div>

        <div class="stats-card">
            <h3>Total PDF Downloads</h3>
            <div class="metric-display">
                <span class="metric-number">{$allTotalDownloads|metric_number}</span>
                <span class="metric-suffix">{$allTotalDownloads|metric_suffix}</span>
            </div>
            <span class="raw-data" title="Exact downloads: {$allTotalDownloads|number_format}">
                <i class="icon-download"></i> {$allTotalDownloads|number_format}
            </span>
        </div>

        <div class="stats-card">
            <h3>Registered Authors</h3>
            <div class="metric-display">
                <span class="metric-number">{$allTotalAuthors|metric_number}</span>
                <span class="metric-suffix">{$allTotalAuthors|metric_suffix}</span>
            </div>
        </div>
    </div>

    <div class="journal-leaderboard-section">
        <h3>Top Performing Journals</h3>
        <ul class="journal-leaderboard-list">
            {foreach from=$journalsStats item=jStat}
                <li class="journal-item">
                    <div class="journal-info">
                        <a href="{url journal=$jStat.path page="index"}">{$jStat.title|escape}</a>
                    </div>
                    <div class="journal-metrics">
                        <span class="metric-badge views">
                            <i class="icon-eye"></i> {$jStat.views|metric_number} {$jStat.views|metric_suffix}
                        </span>
                        <span class="metric-badge downloads">
                            <i class="icon-download"></i> {$jStat.downloads|metric_number} {$jStat.downloads|metric_suffix}
                        </span>
                    </div>
                </li>
            {/foreach}
        </ul>
    </div>
</div>

{include file="common/footer.tpl"}