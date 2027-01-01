<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recupera tu contraseña</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f4f6f4;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;">
<tr><td style="background:#047857;border-radius:12px 12px 0 0;padding:20px 28px;color:#ffffff;font-size:20px;font-weight:bold;"><img src="{{ config('app.url') }}/img/agrocontrol-logo.png" width="36" height="36" alt="" style="vertical-align:middle;margin-right:10px;border-radius:8px;">AgroControl</td></tr>
<tr><td style="padding:28px;font-size:16px;line-height:1.5;">
    <p style="margin:0 0 16px;">Hola, {{ $nombre }}:</p>
    <p style="margin:0 0 16px;">Recibimos un pedido para cambiar la contraseña de tu cuenta. Este es tu código:</p>
    <p style="margin:0 0 20px;padding:16px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;font-family:Consolas,'Courier New',monospace;font-size:16px;word-break:break-all;">{{ $codigo }}</p>
    <ol style="margin:0 0 20px;padding-left:20px;">
        <li>Mantén presionado el código y cópialo completo.</li>
        <li>Vuelve a AgroControl y pégalo en <strong>Código del correo</strong>.</li>
        <li>Escribe tu nueva contraseña.</li>
    </ol>
    <p style="margin:0 0 16px;">El código vence en {{ $minutos }} minutos y sirve una sola vez.</p>
    <p style="margin:0;color:#6b7280;font-size:14px;">Si no lo pediste, ignora este correo: tu contraseña sigue igual. No compartas el código con nadie.</p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
