# Penjaga pilot dari sisi Windows (laptop Windows + WSL). Dijalankan tugas terjadwal
# "Guyub Pilot - Penjaga" tiap 5 menit (cara memasangnya di docs/DEPLOY.md §5).
#
# 1. Tugas "Guyub Pilot - WSL Docker" menjaga WSL tetap hidup (proses `sleep infinity`). Bila proses itu
#    berhenti, WSL ikut mati beserta semua container (kejadian 07–11/11/2026). Di sini tugas itu
#    dinyalakan lagi bila tidak sedang berjalan.
# 2. Lalu docker/pilot-watchdog.sh dijalankan di dalam WSL (memanggil wsl.exe sekaligus menyalakan WSL).

param(
    [string]$Distro = 'Ubuntu-22.04',
    [string]$KeepAliveTask = 'Guyub Pilot - WSL Docker',
    [string]$Script = '/home/mirzahikma/guyub-pilot/docker/pilot-watchdog.sh',
    # Folder Windows tempat salinan arsip backup (disinkronkan Google Drive for Desktop). Kosong = tidak disalin.
    [string]$BackupCopyDir = 'C:\Users\mhikm\Guyub-backup'
)

$task = Get-ScheduledTask -TaskName $KeepAliveTask -ErrorAction SilentlyContinue
if ($null -ne $task -and $task.State -ne 'Running') {
    Start-ScheduledTask -TaskName $KeepAliveTask
    Start-Sleep -Seconds 15
}

$copyDir = ''
if ($BackupCopyDir -ne '') {
    # C:\Users\x\Guyub-backup → /mnt/c/Users/x/Guyub-backup
    $copyDir = '/mnt/' + $BackupCopyDir.Substring(0, 1).ToLower() + ($BackupCopyDir.Substring(2) -replace '\\', '/')
}

wsl.exe -d $Distro -u root -e sh $Script $copyDir
