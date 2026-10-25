Option Explicit
' GUI host avoids the console flash before PowerShell parses -WindowStyle.
If WScript.Arguments.Count <> 3 Then WScript.Quit 2
Dim shell, command, result, i
For i = 0 To 2
    If InStr(WScript.Arguments(i), Chr(34)) > 0 Then WScript.Quit 2
Next
Set shell = CreateObject("WScript.Shell")
command = Q(WScript.Arguments(0)) & " -NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File " & Q(WScript.Arguments(1)) & " -ProjectSlug " & Q(WScript.Arguments(2))
result = shell.Run(command, 0, True)
WScript.Quit result
Function Q(value)
    Q = Chr(34) & value & Chr(34)
End Function
