<#
.SYNOPSIS
    Sets up Microsoft 365 for the mail of the website: an app registration that can only send from one mailbox.

.DESCRIPTION
    Runs in Windows PowerShell 5.1 or 7. Needs Microsoft.Graph.Applications and ExchangeOnlineManagement, and an account
    that may manage app registrations and is in the role group Organization Management of Exchange Online.

    1. App registration with a service principal. It gets NO permission in Entra ID: Mail.Send there is for every mailbox.
    2. RBAC for Applications in Exchange Online: "Application Mail.Send" with a scope of this one mailbox.
    3. A client secret, shown once on the screen and never written to the log.

    Safe to run again: what is there stays. A run again makes a new secret only with -NewSecret.
    Exchange can take up to two hours before the app may send.

.EXAMPLE
    .\graph-mail.ps1 -Mailbox info@example.com -WhatIf

.EXAMPLE
    .\graph-mail.ps1 -Mailbox info@example.com
#>
[CmdletBinding(SupportsShouldProcess = $true)]
param(
    [Parameter(Mandatory = $true)]
    [ValidatePattern("^[^@\s']+@[^@\s']+\.[^@\s']+$")]
    [string]$Mailbox,

    [ValidateNotNullOrEmpty()]
    [string]$AppName = 'Website aquatechservice.nl',

    [ValidateRange(1, 24)]
    [int]$SecretMonths = 24,

    [switch]$NewSecret,

    [string]$LogPath = (Join-Path $env:TEMP ('graph-mail-{0:yyyyMMdd-HHmmss}.log' -f (Get-Date)))
)

Set-StrictMode -Version 2.0
$ErrorActionPreference = 'Stop'

function Write-Log {
    param([string]$Message, [ValidateSet('INFO', 'WARN', 'ERROR')][string]$Level = 'INFO')
    $line = '{0:yyyy-MM-dd HH:mm:ss} [{1}] {2}' -f (Get-Date), $Level, $Message
    Add-Content -Path $LogPath -Value $line -Encoding UTF8 -WhatIf:$false
    switch ($Level) {
        'WARN' { Write-Warning $Message }
        'ERROR' { Write-Host $line -ForegroundColor Red }
        default { Write-Host $line }
    }
}

try {
    foreach ($module in 'Microsoft.Graph.Applications', 'ExchangeOnlineManagement') {
        if (-not (Get-Module -ListAvailable -Name $module)) {
            throw "Module $module ontbreekt. Installeer met: Install-Module $module -Scope CurrentUser"
        }
    }

    Write-Log "Log: $LogPath"
    Import-Module Microsoft.Graph.Applications
    Connect-MgGraph -Scopes 'Application.ReadWrite.All' -NoWelcome
    Connect-ExchangeOnline -ShowBanner:$false
    $tenantId = (Get-MgContext).TenantId

    $address = [string](Get-Mailbox -Identity $Mailbox).PrimarySmtpAddress
    Write-Log "Mailbox gevonden: $address"

    # 1. App registration and service principal
    $filterName = $AppName.Replace("'", "''")
    $apps = @(Get-MgApplication -Filter "displayName eq '$filterName'")
    if ($apps.Count -gt 1) { throw "Er zijn $($apps.Count) app-registraties met de naam '$AppName'. Kies een andere naam met -AppName." }
    $app = $null
    $principal = $null
    $isNew = $apps.Count -eq 0
    if (-not $isNew) {
        $app = $apps[0]
        Write-Log "App-registratie bestaat al: $($app.AppId)"
    }
    elseif ($PSCmdlet.ShouldProcess($AppName, 'App-registratie maken')) {
        $app = New-MgApplication -DisplayName $AppName -SignInAudience 'AzureADMyOrg'
        Write-Log "App-registratie gemaakt: $($app.AppId)"
    }
    if ($app) {
        $principal = @(Get-MgServicePrincipal -Filter "appId eq '$($app.AppId)'") | Select-Object -First 1
        if (-not $principal -and $PSCmdlet.ShouldProcess($AppName, 'Service principal maken')) {
            $principal = New-MgServicePrincipal -AppId $app.AppId
            Write-Log "Service principal gemaakt: $($principal.Id)"
        }
    }

    # A permission in Entra ID adds up to the one in Exchange, and it would be for every mailbox.
    if ($principal) {
        $granted = @(Get-MgServicePrincipalAppRoleAssignment -ServicePrincipalId $principal.Id)
        if ($granted.Count -gt 0) {
            Write-Log "De app heeft al $($granted.Count) applicatiemachtiging(en) in Entra ID. Staat Mail.Send daarbij, haal die weg: hij geldt voor alle mailboxen." 'WARN'
        }
    }

    # 2. Only this mailbox, in Exchange Online
    $scopeName = "$AppName - $address"
    if (-not (Get-ManagementScope | Where-Object { $_.Name -eq $scopeName })) {
        if ($PSCmdlet.ShouldProcess($scopeName, 'Management scope maken')) {
            New-ManagementScope -Name $scopeName -RecipientRestrictionFilter "PrimarySmtpAddress -eq '$address'" | Out-Null
            Write-Log "Management scope gemaakt: $scopeName"
        }
    }
    else { Write-Log "Management scope bestaat al: $scopeName" }

    if ($principal) {
        if (-not (Get-ServicePrincipal | Where-Object { $_.AppId -eq $app.AppId })) {
            if ($PSCmdlet.ShouldProcess($AppName, 'Service principal in Exchange Online maken')) {
                New-ServicePrincipal -AppId $app.AppId -ObjectId $principal.Id -DisplayName $AppName | Out-Null
                Write-Log 'Service principal in Exchange Online gemaakt'
            }
        }

        $assigned = Get-ManagementRoleAssignment -Role 'Application Mail.Send' -ErrorAction SilentlyContinue |
            Where-Object { $_.CustomResourceScope -eq $scopeName }
        if (-not $assigned) {
            if ($PSCmdlet.ShouldProcess($address, 'Rol Application Mail.Send toewijzen')) {
                New-ManagementRoleAssignment -App $principal.Id -Role 'Application Mail.Send' -CustomResourceScope $scopeName | Out-Null
                Write-Log "De app mag mailen als $address"
            }
        }
        else { Write-Log 'Rol Application Mail.Send is al toegewezen' }
    }

    # 3. Client secret
    $secret = $null
    if ($app -and ($isNew -or $NewSecret) -and $PSCmdlet.ShouldProcess($AppName, 'Clientgeheim maken')) {
        $secret = Add-MgApplicationPassword -ApplicationId $app.Id -PasswordCredential @{
            displayName = 'website'
            endDateTime = (Get-Date).ToUniversalTime().AddMonths($SecretMonths)
        }
        Write-Log ('Clientgeheim gemaakt, geldig tot {0:dd-MM-yyyy}' -f $secret.EndDateTime)
    }

    if ($WhatIfPreference) {
        Write-Log 'Dry-run klaar: er is niets gewijzigd.'
    }
    else {
        Test-ServicePrincipalAuthorization -Identity $principal.Id -Resource $address |
            Format-Table RoleName, AllowedResourceScope, InScope -AutoSize | Out-String | Write-Host

        Write-Host 'Vul dit in het beheer van de site in, onder Instellingen > Microsoft 365:' -ForegroundColor Green
        Write-Host "  Mailbox van de afzender : $address"
        Write-Host "  Tenant-ID               : $tenantId"
        Write-Host "  Client-ID               : $($app.AppId)"
        if ($secret) {
            Write-Host "  Clientgeheim            : $($secret.SecretText)"
            Write-Host 'Het clientgeheim is hierna niet meer op te vragen en staat niet in het log.' -ForegroundColor Yellow
        }
        else { Write-Host '  Clientgeheim            : ongewijzigd (nieuw geheim: -NewSecret)' }
        Write-Host 'Het kan tot twee uur duren voordat Exchange Online de machtiging toepast.' -ForegroundColor Yellow
    }
}
catch {
    Write-Log $_.Exception.Message 'ERROR'
    throw
}
finally {
    Disconnect-ExchangeOnline -Confirm:$false -ErrorAction SilentlyContinue
    if (Get-Command Disconnect-MgGraph -ErrorAction SilentlyContinue) { Disconnect-MgGraph -ErrorAction SilentlyContinue | Out-Null }
}
