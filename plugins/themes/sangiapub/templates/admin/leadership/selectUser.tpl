{**
 * templates/admin/leadership/selectUser.tpl
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * Pilih user terdaftar (seluruh aplikasi) untuk dimasukkan ke item Leadership.
 *}
{strip}
	{assign var="pageTitle" value="admin.leadership.members.add"}
	{assign var="pageId" value="admin.leadership.selectUser"}
	{assign var="pageDisplayed" value="site"}
	{include file="common/header.tpl"}
{/strip}

<h3>{$group->getLocalizedTitle()|escape}</h3>

<form name="submit" method="post" action="{url op="addLeadershipMember" path=$group->getId()}">
	<input value="{$csrfToken|escape}" name="csrfToken" type="hidden" />
	<select name="searchField" size="1" class="selectMenu">
		{html_options_translate options=$fieldOptions selected=$searchField}
	</select>
	<select name="searchMatch" size="1" class="selectMenu">
		<option value="contains"{if $searchMatch == 'contains'} selected="selected"{/if}>{translate key="form.contains"}</option>
		<option value="is"{if $searchMatch == 'is'} selected="selected"{/if}>{translate key="form.is"}</option>
		<option value="startsWith"{if $searchMatch == 'startsWith'} selected="selected"{/if}>{translate key="form.startsWith"}</option>
	</select>
	<input type="text" size="15" name="search" class="textField" value="{$search|escape}" />&nbsp;<input type="submit" value="{translate key="common.search"}" class="button" />
</form>

<p>{foreach from=$alphaList item=letter}<a href="{url op="addLeadershipMember" path=$group->getId() searchInitial=$letter}">{if $letter == $searchInitial}<strong>{$letter|escape}</strong>{else}{$letter|escape}{/if}</a> {/foreach}<a href="{url op="addLeadershipMember" path=$group->getId()}">{if $searchInitial==''}<strong>{translate key="common.all"}</strong>{else}{translate key="common.all"}{/if}</a></p>

<div id="users">
<table width="100%" class="listing">
	<tr><td colspan="3" class="headseparator">&nbsp;</td></tr>
	<tr class="heading" valign="bottom">
		<td width="20%">{translate key="user.username"}</td>
		<td width="55%">{translate key="user.name"}</td>
		<td width="25%">{translate key="common.action"}</td>
	</tr>
	{iterate from=users item=user}
		<tr valign="top">
			<td>{$user->getUsername()|escape}</td>
			<td>{$user->getFullName(true)|escape}</td>
			<td><a href="{url op="addLeadershipMember" path=$group->getId()|to_array:$user->getId()}" class="action">{translate key="admin.leadership.members.add"}</a></td>
		</tr>
	{/iterate}
	{if $users->wasEmpty()}
		<tr><td colspan="3" class="nodata">{translate key="admin.leadership.members.noUsers"}</td></tr>
		<tr><td colspan="3" class="endseparator">&nbsp;</td></tr>
	{else}
		<tr><td colspan="3" class="endseparator">&nbsp;</td></tr>
		<tr>
			<td colspan="2" align="left">{page_info iterator=$users}</td>
			<td align="right">{page_links anchor="users" name="users" iterator=$users searchInitial=$searchInitial searchField=$searchField searchMatch=$searchMatch search=$search}</td>
		</tr>
	{/if}
</table>
<input type="button" value="{translate key="common.cancel"}" class="button" onclick="document.location.href='{url op="leadershipMembers" path=$group->getId() escape=false}'" />
</div>

{include file="common/footer.tpl"}
