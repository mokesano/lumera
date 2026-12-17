{**
 * templates/about/leadershipBio.tpl
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * [LUMERA] Profil satu orang Leadership Penerbit (/about/leadership/{userId}).
 * Berbeda dengan daftar Leadership, halaman ini boleh menampilkan afiliasi
 * institusi user (seperti editorial-team-bio).
 *}
{strip}
    {assign var="pageTitle" value="about.publisher.leadership.bio"}
    {include file="common/header.tpl"}
{/strip}

{assign var="profileImage" value=$user->getSetting('profileImage')}
<div id="publisherLeadershipBio" class="wizdam-publisher-page profile row" itemscope itemtype="https://schema.org/Person">
    <section class="column medium-3 publisher-leadership-photo">
        {if $profileImage}
            <picture>
                <source srcset="{$sitePublicFilesDir}/{$profileImage.uploadName|escape:"url"}?as=webp" type="image/webp" />
                <img loading="lazy" width="150" src="{$sitePublicFilesDir}/{$profileImage.uploadName|escape:"url"}" alt="{$user->getFullName()|escape}" itemprop="image" />
            </picture>
        {else}
            <img loading="lazy" width="150" src="//assets.sangia.org/static/images/contactPerson{if $user->getGender() == "F"}F{else}M{/if}.png" alt="{$user->getFullName()|escape}" />
        {/if}
    </section>

    <section class="column medium-9 cms-person">
        <h1 class="publisher-leadership-name" itemprop="name">{$user->getFullName()|escape}</h1>

        {if $positions}
            <ul class="publisher-leadership-positions">
                {foreach from=$positions item=position}
                    <li itemprop="jobTitle">{$position|escape}</li>
                {/foreach}
            </ul>
        {/if}

        {if $user->getLocalizedAffiliation()}
            {assign var="affiliations" value=$user->getLocalizedAffiliation()|explode:"\n"}
            {assign var="affiliationCount" value=$affiliations|@count}
            {foreach from=$affiliations item=affiliation key=index}
                {if $affiliation|trim != ''}
                    <div class="publication-editor-affiliation" itemprop="affiliation">{$affiliation|escape}{if $index == $affiliationCount - 1 && $country}, {$country|escape}{/if}</div>
                {/if}
            {/foreach}
        {elseif $country}
            <div class="publication-editor-affiliation">{$country|escape}</div>
        {/if}

        {if $user->getData('orcid')}
            <p class="publisher-leadership-orcid"><a href="{$user->getData('orcid')|escape}" target="_blank" rel="noopener">ORCID</a></p>
        {/if}

        {if $user->getLocalizedBiography()}
            <div class="publisher-leadership-bio" itemprop="description">
                <h2>{translate key="user.biography"}</h2>
                {$user->getLocalizedBiography()|strip_unsafe_html|nl2br}
            </div>
        {/if}

        <p><a href="{url op="leadership"}">&larr; {translate key="about.publisher.leadership.backToList"}</a></p>
    </section>
</div>

{include file="common/footer.tpl"}
