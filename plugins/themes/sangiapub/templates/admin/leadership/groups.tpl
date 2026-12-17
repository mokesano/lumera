{**
 * templates/admin/leadership/groups.tpl
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * Daftar item besar halaman Leadership Penerbit (/about/leadership).
 * Founder dan Board of Directors adalah item kunci: bisa diganti nama dan
 * diurutkan, tetapi tidak bisa dihapus. Item tanpa anggota tidak tampil
 * di halaman publik.
 *}
{strip}
	{assign var="pageTitle" value="admin.leadership"}
	{assign var="pageId" value="admin.leadership"}
	{assign var="pageDisplayed" value="site"}
	{include file="common/header.tpl"}
{/strip}

<script type="text/javascript">
	{literal}
		$(document).ready(function() { setupTableDND("#dragTable", "moveLeadershipGroup"); });
	{/literal}
</script>

<p class="instruct">{translate key="admin.leadership.description"}</p>

<ul class="menu">
	<li class="current"><a href="{url op="leadership"}">{translate key="admin.leadership.groups"}</a></li>
	<li><a href="{url op="leadershipPositions"}">{translate key="admin.leadership.positions"} ({$positionCount})</a></li>
	<li><a href="{url page="about" op="leadership"}" target="_blank">{translate key="admin.leadership.viewPage"}</a></li>
</ul>

<div id="leadershipGroups">
<table width="100%" class="listing" id="dragTable">
	<tr><td colspan="4" class="headseparator">&nbsp;</td></tr>
	<tr class="heading" valign="bottom">
		<td width="5%">&nbsp;</td>
		<td width="45%">{translate key="admin.leadership.groupTitle"}</td>
		<td width="15%">{translate key="admin.leadership.memberCount"}</td>
		<td width="35%">{translate key="common.action"}</td>
	</tr>
	{foreach from=$groups item=row}
		{assign var="group" value=$row.group}
		<tr valign="top" id="leadershipgroup-{$group->getId()}" class="data">
			<td class="drag">&nbsp;</td>
			<td class="drag">
				{$group->getLocalizedTitle()|escape}
				{if $row.isCore}&nbsp;<span class="instruct">({translate key="admin.leadership.coreGroup"})</span>{/if}
			</td>
			<td class="drag">{$row.memberCount}{if $row.memberCount == 0}&nbsp;<span class="instruct">({translate key="admin.leadership.hiddenWhenEmpty"})</span>{/if}</td>
			<td>
				<a href="{url op="editLeadershipGroup" path=$group->getId()}" class="action">{translate key="common.edit"}</a>&nbsp;|&nbsp;<a href="{url op="leadershipMembers" path=$group->getId()}" class="action">{translate key="admin.leadership.members"}</a>{if !$row.isCore}&nbsp;|&nbsp;<a href="{url op="deleteLeadershipGroup" path=$group->getId()}" onclick="return confirm('{translate|escape:"jsparam" key="admin.leadership.groups.confirmDelete"}')" class="action">{translate key="common.delete"}</a>{/if}&nbsp;|&nbsp;<a href="{url op="moveLeadershipGroup" d=u id=$group->getId()}">&uarr;</a>&nbsp;<a href="{url op="moveLeadershipGroup" d=d id=$group->getId()}">&darr;</a>
			</td>
		</tr>
	{foreachelse}
		<tr><td colspan="4" class="nodata">{translate key="admin.leadership.groups.none"}</td></tr>
	{/foreach}
	<tr><td colspan="4" class="endseparator">&nbsp;</td></tr>
</table>

<input type="button" value="{translate key="admin.leadership.groups.create"}" class="button" onclick="document.location.href='{url op="createLeadershipGroup" escape=false}'" />
</div>

{include file="common/footer.tpl"}
