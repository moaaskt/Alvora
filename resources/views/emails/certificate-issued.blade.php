<div style="font-family: Arial, sans-serif; color: #0f172a; max-width: 560px; margin: 0 auto; padding: 24px;">
    <h1 style="font-size: 22px; margin-bottom: 8px;">Parabéns, {{ $certificate->student_name }}! 🎓</h1>
    <p style="font-size: 15px; line-height: 1.6; color: #334155;">
        Você concluiu <strong>{{ $certificate->course_title }}</strong> e seu certificado já está emitido,
        sem precisar pedir para ninguém.
    </p>
    <p style="margin: 24px 0;">
        <a href="{{ $walletUrl }}"
           style="background: #2563eb; color: #ffffff; text-decoration: none; padding: 12px 20px; border-radius: 12px; font-weight: bold; display: inline-block;">
            Baixar meu certificado
        </a>
    </p>
    <p style="font-size: 13px; color: #64748b; line-height: 1.6;">
        Código de verificação: <strong>{{ $certificate->validation_code }}</strong><br>
        Qualquer pessoa pode confirmar a autenticidade em
        <a href="{{ $verificationUrl }}" style="color: #2563eb;">{{ $verificationUrl }}</a>
    </p>
</div>
