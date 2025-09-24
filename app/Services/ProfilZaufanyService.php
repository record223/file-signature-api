<?php
declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Log;

class ProfilZaufanyService
{
    private string $wsdlUrl;
    private string $certPath;
    private string $certPassword;
    private array $soapOptions;
    public function __construct()
    {
        $this->wsdlUrl = config('profil-zaufany.wsdl_url');
        $this->certPath = config('profil-zaufany.cert_path');
        $this->certPassword = config('profil-zaufany.cert_password');

        $this->soapOptions = [
            'trace' => true,
            'exceptions' => true,
            'cache_wsdl' => WSDL_CACHE_NONE,
            'local_cert' => $this->certPath,
            'passphrase' => $this->certPassword,
            'soap_version' => SOAP_1_1,
            'connection_timeout' => 30,
            'features' => SOAP_SINGLE_ELEMENT_ARRAYS
        ];
    }
    /**
     * Wgraj dokument do podpisu (operacja addDocumentToSigning z usługi TpSigning)
     */
    public function addDocumentToSigning(
        string $xmlDocument,
        string $successUrl,
        string $failureUrl,
        ?string $additionalInfo = null
    ): array {
        try {
            $soapClient = new \SoapClient($this->wsdlUrl, $this->soapOptions);

            $request = [
                'doc' => base64_encode($xmlDocument),
                'successURL' => $successUrl,
                'failureURL' => $failureUrl
            ];

            if ($additionalInfo) {
                $request['additionalInfo'] = $additionalInfo;
            }

            $response = $soapClient->addDocumentToSigning($request);

            Log::info('PZ addDocumentToSigning success', ['response' => $response]);

            return [
                'success' => true,
                'signing_url' => $response->addDocumentToSigningReturn ?? null,
                'data' => $response
            ];

        } catch (\SoapFault $e) {
            Log::error('PZ SOAP Fault in addDocumentToSigning', [
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
                'fault' => $e->faultstring ?? null
            ]);

            return [
                'success' => false,
                'error' => $this->parseSoapError($e),
                'error_code' => $this->extractErrorCode($e)
            ];

        } catch (\Exception $e) {
            Log::error('PZ Exception in addDocumentToSigning', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'error' => 'Błąd komunikacji z systemem Profil Zaufany'
            ];
        }
    }

    /**
     * Pobierz podpisany dokument (operacja getSignedDocument z usługi TpSigning)
     */
    public function getSignedDocument(string $signingUrl): array
    {
        try {
            $soapClient = new \SoapClient($this->wsdlUrl, $this->soapOptions);

            $request = [
                'id' => $signingUrl
            ];

            $response = $soapClient->getSignedDocument($request);

            $signedDocumentBase64 = $response->getSignedDocumentReturn ?? null;
            $signedDocument = $signedDocumentBase64 ? base64_decode($signedDocumentBase64) : null;

            Log::info('PZ getSignedDocument success');

            return [
                'success' => true,
                'signed_document' => $signedDocument,
                'signed_document_base64' => $signedDocumentBase64,
                'data' => $response
            ];

        } catch (\SoapFault $e) {
            Log::error('PZ SOAP Fault in getSignedDocument', [
                'error' => $e->getMessage(),
                'signing_url' => $signingUrl,
                'fault' => $e->faultstring ?? null
            ]);

            return [
                'success' => false,
                'error' => $this->parseSoapError($e),
                'error_code' => $this->extractErrorCode($e)
            ];

        } catch (\Exception $e) {
            Log::error('PZ Exception in getSignedDocument', [
                'error' => $e->getMessage(),
                'signing_url' => $signingUrl
            ]);

            return [
                'success' => false,
                'error' => 'Błąd pobierania podpisanego dokumentu'
            ];
        }
    }

    /**
     * Weryfikuj podpisany dokument (operacja verifySignedDocument z usługi TpSigning)
     */
    public function verifySignedDocument(string $signedXmlDocument): array
    {
        try {
            $soapClient = new \SoapClient($this->wsdlUrl, $this->soapOptions);

            $request = [
                'document' => base64_encode($signedXmlDocument)
            ];

            $response = $soapClient->verifySignedDocument($request);

            $verificationResult = $response->verifySignedDocumentReturn ?? null;

            // Parsuj XML z wynikiem weryfikacji
            $verificationXml = null;
            if ($verificationResult) {
                $verificationXml = simplexml_load_string($verificationResult);
            }

            Log::info('PZ verifySignedDocument success');

            return [
                'success' => true,
                'verification_result' => $verificationResult,
                'verification_xml' => $verificationXml,
                'is_valid' => $this->parseVerificationResult($verificationXml),
                'data' => $response
            ];

        } catch (\SoapFault $e) {
            Log::error('PZ SOAP Fault in verifySignedDocument', [
                'error' => $e->getMessage(),
                'fault' => $e->faultstring ?? null
            ]);

            return [
                'success' => false,
                'error' => $this->parseSoapError($e),
                'error_code' => $this->extractErrorCode($e)
            ];

        } catch (\Exception $e) {
            Log::error('PZ Exception in verifySignedDocument', [
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => 'Błąd weryfikacji podpisu'
            ];
        }
    }

    /**
     * Sprawdź czy użytkownik ma profil zaufany (operacja hasTrustedProfilePerson)
     */
    public function hasTrustedProfilePerson(string $tgsid): array
    {
        try {
            $soapClient = new SoapClient($this->wsdlUrl, $this->soapOptions);

            $request = [
                'tgsid' => $tgsid
            ];

            $response = $soapClient->hasTrustedProfilePerson($request);

            $hasTrustedProfile = $response->hasTrustedProfilePersonReturn ?? false;

            Log::info('PZ hasTrustedProfilePerson success', ['result' => $hasTrustedProfile]);

            return [
                'success' => true,
                'has_trusted_profile' => $hasTrustedProfile,
                'data' => $response
            ];

        } catch (SoapFault $e) {
            Log::error('PZ SOAP Fault in hasTrustedProfilePerson', [
                'error' => $e->getMessage(),
                'tgsid' => $tgsid,
                'fault' => $e->faultstring ?? null
            ]);

            return [
                'success' => false,
                'error' => $this->parseSoapError($e),
                'error_code' => $this->extractErrorCode($e)
            ];

        } catch (Exception $e) {
            Log::error('PZ Exception in hasTrustedProfilePerson', [
                'error' => $e->getMessage(),
                'tgsid' => $tgsid
            ]);

            return [
                'success' => false,
                'error' => 'Błąd sprawdzania profilu zaufanego'
            ];
        }
    }

    /**
     * Parsuj błąd SOAP do czytelnej wiadomości
     */
    private function parseSoapError(SoapFault $e): string
    {
        $message = $e->getMessage();

        // Wyciągnij czytelną wiadomość z SOAP Fault
        if (isset($e->faultstring)) {
            $message = $e->faultstring;
        }

        // Usuń niepotrzebne prefiksy
        $message = preg_replace('/^\d+:\s*/', '', $message);

        return $message;
    }

    /**
     * Wyciągnij kod błędu z SOAP Fault
     */
    private function extractErrorCode(SoapFault $e): ?int
    {
        // Spróbuj wyciągnąć kod z początku wiadomości (format "600: Błąd...")
        if (preg_match('/^(\d{3}):\s*/', $e->faultstring ?? '', $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * Parsuj wynik weryfikacji z XML
     */
    private function parseVerificationResult($verificationXml): bool
    {
        if (!$verificationXml) {
            return false;
        }

        // Sprawdź ValidDocumentSignature
        $validDocumentSignature = (string) $verificationXml->ValidDocumentSignature;

        return $validDocumentSignature === 'true';
    }

    /**
     * Generuj unikalny callId dla żądań
     */
    private function generateCallId(): string
    {
        return (string) mt_rand(1000000000000000000, 9223372036854775807);
    }

    /**
     * Generuj timestamp dla żądań
     */
    private function generateTimestamp(): string
    {
        return now()->toISOString();
    }
}
