{**
 * templates/about/leadership.tpl
 *
 * Copyright (c) 2024-2026 Sangia Lumera Frontedge
 * Copyright (c) 2024-2026 Rochmady and Codecanau
 * Distributed under the GNU GPL v3.
 *
 * [LUMERA] Halaman Kepemimpinan Penerbit (/about/leadership) -- level root.
 * Pembuka  : teks 'publisherLeaderships' (Admin > About Publisher Settings).
 * Isi      : item Leadership (Founder, Board of Directors, dst.) beserta
 *            orangnya, dikelola di Admin > Publisher Leadership. Item tanpa
 *            anggota tidak dirender (lihat PublisherLeadershipService).
 * Per orang: foto, nama lengkap, jabatan (bisa lebih dari satu), bio.
 *            Afiliasi sengaja TIDAK ditampilkan di sini -- leadership
 *            lembaga penerbitan tidak terikat afiliasi institusi riset.
 *            Afiliasi hanya tampil di halaman profil (leadershipBio.tpl).
 *}
{strip}
    {assign var="pageTitle" value="about.publisher.leadership"}
    {include file="common/header.tpl"}
{/strip}

<div id="publisherLeadership" class="wizdam-publisher-page">
    <h2 class="u-hide">{$siteTitle|escape}</h2>

    {if $pageContent|trim != ''}
        <div class="wi-page-content publisher-leadership-intro">
            {$pageContent|nl2br}
        </div>
    {/if}

    {foreach from=$sections item=section}
        {assign var="group" value=$section.group}
        <div class="publication-editors publisher-leadership-group" id="leadership-group-{$group->getId()}">
            <h2 class="publication-editor-type">{$group->getLocalizedTitle()|escape}</h2>

            {foreach from=$section.members item=member}
                {assign var="user" value=$member.user}
                {assign var="profileImage" value=$user->getSetting('profileImage')}
                <div class="publication-editor c-card__name publisher-leadership-person" id="leader-{$user->getId()}" itemscope itemtype="https://schema.org/Person">
                    <a class="publisher-leadership-photo" href="{url op="leadership" path=$user->getId()}" title="{$user->getFullName()|escape}">
                        {if $profileImage}
                            <picture>
                                <source srcset="{$sitePublicFilesDir}/{$profileImage.uploadName|escape:"url"}?as=webp" type="image/webp" />
                                <img class="lazyload" loading="lazy" src="{$sitePublicFilesDir}/{$profileImage.uploadName|escape:"url"}" alt="{$user->getFullName()|escape}" itemprop="image" />
                            </picture>
                        {else}
                            <img class="lazyload" loading="lazy" src="//assets.sangia.org/static/images/contactPerson{if $user->getGender() == "F"}F{else}M{/if}.png" alt="{$user->getFullName()|escape}" />
                        {/if}
                    </a>

                    <div class="publication-editor-name cms-person">
                        <h3 class="card__title">
                            <a class="card__link" href="{url op="leadership" path=$user->getId()}" title="{$user->getFullName()|escape}" itemprop="name">{$user->getFullName()|escape}</a>
                        </h3>
                        {if $member.positions}
                            <ul class="publisher-leadership-positions">
                                {foreach from=$member.positions item=position}
                                    <li itemprop="jobTitle">{$position|escape}</li>
                                {/foreach}
                            </ul>
                        {/if}
                    </div>

                    {if $user->getLocalizedBiography()}
                        <div class="publisher-leadership-bio" itemprop="description">
                            {$user->getLocalizedBiography()|strip_unsafe_html|nl2br}
                        </div>
                    {/if}

                    <div class="clearfix"></div>
                </div>
            {/foreach}

            <div class="clearfix"></div>
        </div>
    {foreachelse}
        {if $pageContent|trim == ''}
            <p class="wi-page-empty">{translate key="about.publisher.noContent"}</p>
        {/if}
    {/foreach}
</div>

{include file="common/footer.tpl"}
