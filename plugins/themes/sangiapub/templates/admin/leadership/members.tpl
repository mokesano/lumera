{**
 * templates/admin/leadership/members.tpl
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * Anggota satu item besar Leadership beserta jabatannya.
 *}
{strip}
	{assign var="pageTitle" value="admin.leadership.members"}
	{assign var="pageId" value="admin.leadership.members"}
	{assign var="pageDisplayed" value="site"}
	{include file="common/header.tpl"}
{/strip}

<script type="text/javascript">
	{literal}
		$(document).ready(function() { setupTableDND("#dragTable", {/literal}"{url op="moveLeadershipMember" path=$group->getId() escape=false}"{literal}); });
	{/literal}
</script>

<ul class="menu">
	<li><a href="{url op="editLeadershipGroup" path=$group->getId()}">{translate key="admin.leadership.groups.edit"}</a></li>
	<li class="current"><a href="{url op="leadershipMembers" path=$group->getId()}">{translate key="admin.leadership.members"}</a></li>
	<li><a href="{url op="leadershipPositions"}">{translate key="admin.leadership.positions"}</a></li>
</ul>

<h3>{$group->getLocalizedTitle()|escape}</h3>

<div id="leadershipMembers">
<table width="100%" class="listing" id="dragTable">
	<tr><td colspan="4" class="headseparator">&nbsp;</td></tr>
	<tr class="heading" valign="bottom">
		<td width="5%">&nbsp;</td>
		<td width="35%">{translate key="user.name"}</td>
		<td width="35%">{translate key="admin.leadership.positions"}</td>
		<td width="25%">{translate key="common.action"}</td>
	</tr>
	{foreach from=$members item=row}
		{assign var="member" value=$row.user}
		<tr valign="top" id="leadershipmember-{$member->getId()}" class="data">
			<td class="drag">&nbsp;</td>
			<td class="drag">{$member->getFullName()|escape}</td>
			<td class="drag">{if $row.positions}{', '|implode:$row.positions|escape}{else}<span class="instruct">&mdash;</span>{/if}</td>
			<td>
				<a href="{url op="leadershipMemberPositions" path=$group->getId()|to_array:$member->getId()}" class="action">{translate key="admin.leadership.setPositions"}</a>&nbsp;|&nbsp;<a href="{url op="deleteLeadershipMember" path=$group->getId()|to_array:$member->getId()}" onclick="return confirm('{translate|escape:"jsparam" key="admin.leadership.members.confirmDelete"}')" class="action">{translate key="common.delete"}</a>&nbsp;|&nbsp;<a href="{url op="moveLeadershipMember" path=$group->getId() d=u id=$member->getId()}">&uarr;</a>&nbsp;<a href="{url op="moveLeadershipMember" path=$group->getId() d=d id=$member->getId()}">&darr;</a>
			</td>
		</tr>
	{foreachelse}
		<tr><td colspan="4" class="nodata">{translate key="admin.leadership.members.none"}</td></tr>
	{/foreach}
	<tr><td colspan="4" class="endseparator">&nbsp;</td></tr>
</table>

<input type="button" value="{translate key="admin.leadership.members.add"}" class="button" onclick="document.location.href='{url op="addLeadershipMember" path=$group->getId() escape=false}'" />
</div>

{include file="common/footer.tpl"}
