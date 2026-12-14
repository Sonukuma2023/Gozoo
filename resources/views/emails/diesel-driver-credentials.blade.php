<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>GOZOO Diesel Driver Account</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e2e8f0;">
          <tr>
            <td style="background:linear-gradient(135deg,#0f172a,#0369a1);padding:28px 32px;color:#ffffff;">
              <p style="margin:0;font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#bae6fd;font-weight:700;">GOZOO Diesel Fleet</p>
              <h1 style="margin:6px 0 0;font-size:22px;font-weight:800;">Welcome aboard, {{ $driver->name }}</h1>
            </td>
          </tr>

          <tr>
            <td style="padding:28px 32px;font-size:14px;line-height:1.65;color:#334155;">
              <p style="margin:0 0 14px;">
                You have been registered as an authorized diesel delivery driver under
                <strong style="color:#0f172a;">{{ $distributor->company_name }}</strong> on the GOZOO platform.
              </p>

              <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:18px 20px;margin:18px 0;">
                <p style="margin:0 0 10px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#0369a1;">Driver Profile &amp; Login Credentials</p>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="4" style="font-size:13px;">
                  <tr>
                    <td style="color:#64748b;width:150px;">Distributor:</td>
                    <td style="font-weight:700;color:#0f172a;">{{ $distributor->company_name }}</td>
                  </tr>
                  <tr>
                    <td style="color:#64748b;">Login Email:</td>
                    <td style="font-weight:700;color:#0f172a;">{{ $driver->email }}</td>
                  </tr>
                  <tr>
                    <td style="color:#64748b;">Driving License:</td>
                    <td style="font-weight:600;color:#0f172a;">{{ $driver->license_number }}</td>
                  </tr>
                  @if($driver->vehicle)
                    <tr>
                      <td style="color:#64748b;">Assigned Tanker:</td>
                      <td style="font-weight:600;color:#0f172a;">{{ $driver->vehicle->registration_number }} ({{ number_format($driver->vehicle->tanker_capacity_liters) }} Ltr)</td>
                    </tr>
                  @endif
                </table>
              </div>

              <p style="margin:0 0 16px;font-size:13px;color:#475569;">
                Please sign in to your GOZOO account using your registered email to view assigned deliveries and share live GPS updates.
              </p>

              <p style="margin:22px 0;">
                <a href="{{ url('/diesel-driver') }}" style="display:inline-block;background:#0284c7;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 24px;border-radius:10px;">
                  Open Diesel Driver Panel
                </a>
              </p>

              <p style="margin:0;font-size:12px;color:#64748b;">
                If you have any questions about your assigned deliveries, please contact {{ $distributor->company_name }} at {{ $distributor->mobile_number }}.
              </p>
            </td>
          </tr>

          <tr>
            <td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 32px;font-size:11px;color:#94a3b8;text-align:center;">
              &copy; {{ date('Y') }} GOZOO Mobility &amp; Fuel Delivery. All rights reserved.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
