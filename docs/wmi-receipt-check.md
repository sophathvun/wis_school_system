# WMI public receipt checks

Receipt images are processed locally. No paid OCR API is used. Upload checks return only a receipt-like/uncertain result; extracted text is not saved or returned to the browser. Original receipts remain in private storage under the existing staff permissions. Temporary OCR images are deleted after processing.

## Live Ubuntu server

Install Tesseract and English language data:

```sh
sudo apt-get update
sudo apt-get install tesseract-ocr tesseract-ocr-eng python3-opencv opencv-data
```

PHP GD must be enabled. The web/PHP service account must be able to execute Tesseract and write to `storage/app/private/wmi-ocr-tmp`. Each OCR process has a 12-second timeout. A second grayscale/inverted pass is attempted for unrecognized images to improve dark-theme receipts. Images over 16 megapixels are routed to manual review; accepted images are scaled to at most 2400 pixels per side for OCR only. The original upload is preserved.

Optional environment configuration:

```dotenv
WMI_RECEIPT_OCR_BINARY=/usr/bin/tesseract
WMI_RECEIPT_OCR_LANGUAGE=eng
WMI_RECEIPT_FACE_PYTHON=/usr/bin/python3
```

Run `php artisan config:cache` after environment changes. On Windows, if Tesseract is unavailable, the system tries the installed Windows OCR engine through `scripts/wmi-receipt-ocr.ps1`. An OCR language must be installed for the web service account.

## Review behavior

A receipt-like result requires payment/transaction text, amount information, and supporting transfer details, or a bank-layout combination of a USD/KHR amount, Savings/Mobile Savings label, separate transaction number and either a dated time or account number. This supports Khmer bank screens without an English transfer heading. It is a text heuristic, not payment verification. A separate local face detector blocks portrait-like images without recognizable receipt text. It can produce false positives and false negatives. Accountants must verify the bank transaction before approving payment.

Unrecognized images, PDFs, unreadable images, OCR failures and timeouts offer the student another upload or an explicit accountant review choice. Submission rechecks the actual file on the server and requires that choice for uncertain receipts. Selecting another file resets the choice. Correction submissions follow the same checks. Review requests appear in the staff list, application details and existing submission audit information. Detected personal photos cannot use the manual review override: the selected file is cleared, SweetAlert requests a receipt, and the server rejects the same image even if an attacker supplies the manual review flag. No automatic payment approval is performed.

Face detection uses Windows FaceDetector locally and OpenCV on Linux. It detects faces occupying at least 2% of the image area, without identifying the person or storing face coordinates. Images containing recognizable receipt text remain eligible for accountant verification to avoid blocking receipts with small profile images. If the detector is unavailable, the file remains subject to OCR and manual review; this is not guaranteed classification of every personal photo.

OCR assessments are cached by file SHA-256 for 30 minutes without extracted text. This is not duplicate-payment detection; repeated receipt detection remains separate work.

## Live/local recognition differences

Windows uses Windows OCR when Tesseract is absent; Linux uses Tesseract. Their accuracy differs. Small screenshots are enlarged up to 3 times (maximum 2400 pixels per side); a second inverted pass uses Tesseract block mode. Deploy updated code and clear old cached assessments after OCR configuration changes.

Run on Ubuntu:

```sh
sudo apt-get install tesseract-ocr tesseract-ocr-eng tesseract-ocr-khm
sudo -u www-data php artisan wmi:check-receipt-ocr
```

For Khmer receipts, set `WMI_RECEIPT_OCR_LANGUAGE=eng+khm` and `WMI_RECEIPT_OCR_BINARY=/usr/bin/tesseract` in `.env`, then run `php artisan config:cache`. The configured languages must appear in the diagnostic language list. Diagnose a saved receipt using `sudo -u www-data php artisan wmi:check-receipt-ocr /absolute/path/to/receipt.jpg`. The diagnostic prints only the classification and reason, not receipt text. CLI PHP and PHP-FPM can have different extensions and disabled process functions, so verify the web runtime too if the CLI succeeds but uploads still fail.

Recognition also retries English-only OCR for Latin currency/account labels that can be missed by mixed Khmer/English OCR. For portrait phone screenshots that remain unrecognized, a contrast-enhanced pass reads the middle panel (28%?71% of image height), while retaining text from the full image. This does not relax receipt evidence requirements. The assessment cache version changes with this processing update, so old failures are not reused after deployment.

Version v7 adds an English OCR pass over the right-hand receipt value column in portrait screenshots, enlarged and converted to black/white. This targets faint Savings, currency and transaction text in light-theme bank receipts. Diagnostic output includes `receipt_values` evidence; it does not weaken classification requirements. Cropping is a fallback and may not match every bank layout.
