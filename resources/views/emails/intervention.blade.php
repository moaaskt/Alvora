<!DOCTYPE html>
<html lang="pt-BR">
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.6;">
    <p>{{ $intervention->message }}</p>
    @if($courseTitle)
        <p>Curso: <strong>{{ $courseTitle }}</strong>@if($lessonTitle) · próxima aula: <strong>{{ $lessonTitle }}</strong>@endif</p>
    @endif
    <p><a href="{{ $dashboardUrl }}">Continuar de onde parei</a></p>
    <p style="color:#64748b; font-size: 13px;">
        Você recebe este e-mail porque ativou os lembretes de retomada.
        <a href="{{ $preferencesUrl }}">Desativar em 1 clique nas preferências</a>.
    </p>
</body>
</html>
