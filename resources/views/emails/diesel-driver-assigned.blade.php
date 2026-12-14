<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>New Diesel Delivery Assigned</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e2e8f0;">
          <tr>
            <td style="background:linear-gradient(135deg,#0f172a,#0284c7);padding:26px 32px;color:#ffffff;">
              <p style="margin:0;font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#bae6fd;font-weight:700;">Delivery Dispatch Notice</p>
              <h1 style="margin:6px 0 0;font-size:21px;font-weight:800;">Order {{ $order->order_number }} Assigned to You</h1>
            </td>
          </tr>

          <tr>
            <td style="padding:28px 32px;font-size:14px;line-height:1.65;color:#334155;">
              <p style="margin:0 0 14px;">
                Hello <strong>{{ $driver->name }}</strong>,
              </p>
              <p style="margin:0 0 16px;">
                <strong>{{ $distributor->company_name }}</strong> has assigned a new diesel delivery order to you. Please review the dispatch details below and start live GPS tracking when departing.
              </p>

              <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:18px 20px;margin:16px 0;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="5" style="font-size:13px;">
                  <tr>
                    <td style="color:#64748b;width:155px;">Order Number:</td>
                    <td style="font-weight:800;color:#0f172a;">{{ $order->order_number }}</td>
                  </tr>
                  <tr>
                    <td style="color:#64748b;">Diesel Quantity:</td>
                    <td style="font-weight:800;color:#0369a1;">{{ number_format((float) $order->quantity_liters, 2) }} Litres ({{ $order->diesel_type }})</td>
                  </tr>
                  <tr>
                    <td style="color:#64748b;">Assigned Tanker:</td>
                    <td style="font-weight:700;color:#0f172a;">{{ $vehicle->registration_number }} • {{ $vehicle->vehicle_type }} ({{ number_format($vehicle->tanker_capacity_liters) }} Ltr)</td>
                  </tr>
                  <tr>
                    <td style="color:#64748b;">Customer Name:</td>
                    <td style="font-weight:700;color:#0f172a;">{{ $order->customer_name }} ({{ $order->mobile_number }})</td>
                  </tr>
                  <tr>
                    <td style="color:#64748b;">Delivery Address:</td>
                    <td style="font-weight:600;color:#0f172a;">{{ $order->delivery_address }}</td>
                  </tr>
                  <tr>
                    <td style="color:#64748b;">Scheduled Date &amp; Time:</td>
                    <td style="font-weight:600;color:#0f172a;">{{ $order->delivery_date?->format('d M Y') ?? $order->delivery_date }} at {{ $order->delivery_time }}</td>
                  </tr>
                </table>
              </div>

              <p style="margin:22px 0;">
                <a href="{{ url('/diesel-driver') }}" style="display:inline-block;background:#0284c7;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 24px;border-radius:10px;">
                  View Order &amp; Start Delivery
                </a>
              </p>

              <p style="margin:0;font-size:12px;color:#64748b;">
                Distributor Contact: {{ $distributor->company_name }} ({{ $distributor->mobile_number }})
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
