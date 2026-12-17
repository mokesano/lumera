{**
 * templates/admin/leadership/memberPositions.tpl
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * Centang jabatan (bisa lebih dari satu) untuk satu anggota Leadership.
 *}
{strip}
	{assign var="pageTitle" value="admin.leadership.setPositions"}
	{assign var="pageId" value="admin.leadership.memberPositions"}
	{assign var="pageDisplayed" value="site"}
	{include file="common/header.tpl"}
{/strip}

<h3>{$member->getFullName()|escape}</h3>
<p class="instruct">{translate key="admin.leadership.setPositions.description"}</p>

<form id="leadershipMemberPositionsForm" method="post" action="{url op="saveLeadershipMemberPositions"}">
	<input value="{$csrfToken|escape}" name="csrfToken" type="hidden" />
	<input type="hidden" name="groupId" value="{$group->getId()}" />
	<input type="hidden" name="userId" value="{$member->getId()}" />

	{if $positions}
		<ul class="leadership-position-options">
		{foreach from=$positions item=position}
			{assign var="positionId" value=$position->getId()}
			<li>
				<input type="checkbox" name="positionIds[]" value="{$positionId}" id="position-{$positionId}"{if $selectedPositions[$positionId]} checked="checked"{/if} />
				<label for="position-{$positionId}">{$position->getLocalizedTitle()|escape}</label>
			</li>
		{/foreach}
		</ul>
	{else}
		<p class="nodata">{translate key="admin.leadership.positions.none"}</p>
	{/if}

	<p>
		{if $positions}<input type="submit" value="{translate key="common.save"}" class="button defaultButton" />{/if}
		<input type="button" value="{translate key="admin.leadership.positions.manage"}" class="button" onclick="document.location.href='{url op="leadershipPositions" escape=false}'" />
		<input type="button" value="{translate key="common.cancel"}" class="button" onclick="document.location.href='{url op="leadershipMembers" path=$group->getId() escape=false}'" />
	</p>
</form>

{include file="common/footer.tpl"}
