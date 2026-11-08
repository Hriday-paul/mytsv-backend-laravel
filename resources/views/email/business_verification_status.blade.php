<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Business Verification Status</title>

    <style>
        body,
        p,
        h1,
        a {
            margin: 0;
            padding: 0;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }

        body {
            background-color: #f5f7fa;
            padding: 20px 10px;
            color: #444444;
        }

        .email-container {
            max-width: 600px;
            background-color: #ffffff;
            margin: 0 auto;
            border-radius: 10px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(90deg, #dc3545, #dc3545);
            padding: 25px 30px;
            color: #ffffff;
            text-align: center;
            font-size: 24px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .content {
            padding: 30px 35px;
        }

        .content p {
            font-size: 16px;
            line-height: 1.6;
            margin-bottom: 18px;
            color: #555555;
        }

        .content p.greeting {
            font-weight: 600;
            color: #333333;
        }

        .status-box {
            padding: 16px 18px;
            border-radius: 6px;
            margin: 20px 0;
            font-size: 15px;
        }

        .approved {
            background-color: #e8f6ee;
            color: #1e7e34;
            border-left: 4px solid #28a745;
        }

        .rejected {
            background-color: #fdecea;
            color: #a71d2a;
            border-left: 4px solid #dc3545;
        }

        .footer {
            background-color: #f0f2f7;
            text-align: center;
            padding: 20px 30px;
            font-size: 13px;
            color: #888888;
            border-top: 1px solid #e2e4e8;
        }

        @media only screen and (max-width: 620px) {
            .email-container {
                width: 100% !important;
                border-radius: 0;
                box-shadow: none;
            }

            .header {
                font-size: 20px;
                padding: 20px 15px;
            }

            .content {
                padding: 20px 15px;
            }

            .footer {
                font-size: 12px;
                padding: 15px;
            }
        }
    </style>
</head>

<body>
    <div class="email-container" role="article" aria-roledescription="email">
        <div class="header">Business Verification Status</div>

        <div class="content">
            <p class="greeting">Hello {{ $data['user_name'] }},</p>

            <p>
                We have reviewed your
                <strong>business verification request</strong>. Below is the
                status of your submission:
            </p>

            @if ($data['status'] === 'approved')
                <div class="status-box approved">
                    🎉 <strong>Approved!</strong><br />
                    Your business verification has been successfully approved.
                    Your account is now marked as <strong>Verified</strong>.
                </div>

                <p>
                    You can now enjoy all the features available for verified
                    businesses.
                </p>
            @else
                <div class="status-box rejected">
                    ❌ <strong>Rejected</strong><br />
                    Unfortunately, your business verification request has been
                    rejected.
                </div>

                <p>
                    <strong>Reason:</strong><br />
                    {{ $data['admin_note'] }}
                </p>

                <p>
                    You may update your information and submit a new
                    verification request at any time.
                </p>
            @endif

            <p>
                If you have any questions, please contact our
                <a href="">support team</a>. We’re always here to help.
            </p>
        </div>

        <div class="footer">
            &copy; {{ date('Y') }} MYTSV. All rights reserved.
        </div>
    </div>
</body>

</html>
