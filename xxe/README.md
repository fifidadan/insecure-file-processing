# XML External Entity Injection (XXE)

**CWE-611 · OWASP WebGoat · Java · Docker · Burp Suite**

## 1. Project Overview

This project investigates XML External Entity Injection in OWASP WebGoat, demonstrates the vulnerability in an isolated laboratory, implements a source-code-level mitigation, and verifies the fix through manual and automated security testing.

## 2. Laboratory Environment

| Component | Technology |
| --- | --- |
| Target | OWASP WebGoat v2026.5 |
| Language | Java |
| XML processing | JAXB and StAX |
| Containerization | Docker |
| Manual testing | Burp Suite |
| Automated testing | JUnit 5 |
| Version control | Git and GitHub |

| Instance | Local address |
| --- | --- |
| Vulnerable | http://localhost:8080/WebGoat |
| Mitigated | http://localhost:8081/WebGoat |

![Both containers running](screenshots/13_both_containers_running.png)

## 3. Vulnerability Overview

XXE occurs when an insecure XML parser processes external entity references in untrusted XML. Depending on the environment, consequences may include local file disclosure, SSRF and denial of service.

## 4. Vulnerability Demonstration

A legitimate comment established baseline behavior in the Simple XXE lesson. Burp Suite was used to inspect the XML request and verify the vulnerable behavior in the local laboratory.

The vulnerable instance returned `lessonCompleted: true` during the XXE test.

[Original request evidence](screenshots/16_burp_intercepted_request.png) · [Vulnerable test evidence](screenshots/17_xxe_successful_exploitation.png)

## 5. Root Cause Analysis

The affected logic is in `src/main/java/org/owasp/webgoat/lessons/xxe/CommentsCache.java`.

The application uses `XMLInputFactory` to create an XML stream reader and JAXB to deserialize input. In the original implementation, security restrictions depended on the `securityEnabled` parameter, leaving an insecure parsing path.

![Original parser](screenshots/07_original_parser_code.png)

## 6. Mitigation

The parser was hardened unconditionally before processing untrusted XML.

```java
var jc = JAXBContext.newInstance(Comment.class);
var xif = XMLInputFactory.newInstance();

xif.setProperty(XMLInputFactory.SUPPORT_DTD, false);
xif.setProperty(XMLInputFactory.IS_SUPPORTING_EXTERNAL_ENTITIES, false);
xif.setProperty(XMLConstants.ACCESS_EXTERNAL_DTD, "");
xif.setProperty(XMLConstants.ACCESS_EXTERNAL_SCHEMA, "");

var xsr = xif.createXMLStreamReader(new StringReader(xml));
```

| Control | Purpose |
| --- | --- |
| `SUPPORT_DTD = false` | Disable DTD processing |
| `IS_SUPPORTING_EXTERNAL_ENTITIES = false` | Disable external entity processing |
| `ACCESS_EXTERNAL_DTD = ""` | Restrict external DTD access |
| `ACCESS_EXTERNAL_SCHEMA = ""` | Configure external schema access restrictions |
| Unconditional configuration | Apply protection regardless of `securityEnabled` |

See the [mitigation patch](mitigation/webgoat-xxe-fix.patch). The patch also installs curl in the Docker image for laboratory purposes; this is unrelated to the XXE fix.

## 7. Mitigation Verification

The mitigated instance rejected the tested entity reference with an XML parsing exception and returned `lessonCompleted: false`. HTTP 200 indicated that the application returned a response, not that XML processing succeeded.

[Mitigation verification evidence](screenshots/18_xxe_blocked_after_fix.png)

## 8. Automated Security Testing

Four JUnit test methods are provided in [SecureXmlParserTest.java](tests/SecureXmlParserTest.java).

| Test | Expected behavior |
| --- | --- |
| `legitimateXmlShouldBeAccepted` | Accept valid XML |
| `malformedXmlShouldBeRejected` | Reject malformed XML |
| `undefinedEntityShouldBeRejected` | Reject undefined entities |
| `dtdEntityShouldBeRejected` | Reject a DTD-defined entity reference |

The legitimate XML and DTD entity tests cover both values of `securityEnabled`. Manual testing separately verifies the external entity scenario.

[Test execution evidence](screenshots/15_secure_parser_tests.png)

## 9. Regression Testing

A legitimate XML comment was submitted to the mitigated instance and successfully displayed in the WebGoat interface, confirming that normal comment submission remained functional.

![Regression testing](screenshots/20_secure_regression_ui.png)

## 10. Results

| Test case | Instance | Observed result |
| --- | --- | --- |
| XXE demonstration | Vulnerable | Successful |
| XXE verification | Mitigated | Blocked |
| Legitimate XML submission | Mitigated | Successful |
| Comment display | Mitigated | Successful |

## 11. Repository Structure

```text
xxe/
├── README.md
├── .gitignore
├── mitigation/
│   └── webgoat-xxe-fix.patch
├── tests/
│   └── SecureXmlParserTest.java
└── screenshots/
```

The local upstream WebGoat source directory is excluded from Git. The repository retains the patch, test class, documentation and experimental evidence.

## 12. Reproduction Overview

1. Obtain the OWASP WebGoat v2026.5 source code.
2. Build and deploy the original application in an isolated local environment.
3. Apply the mitigation patch to a separate source copy.
4. Place the JUnit test class in the corresponding WebGoat test package.
5. Build and deploy the mitigated instance.
6. Execute the automated tests and verify legitimate XML processing.
7. Compare the results with the documented laboratory evidence.

## 13. Experimental Evidence

The [screenshots directory](screenshots/) contains environment setup, source analysis, build, testing and regression evidence.

## 14. Limitations and Further Improvements

The results cover the selected XXE scenario and legitimate comment submission, not the entire application. The mitigated application also exposes detailed Java exception traces. Production applications should retain such details in server-side logs and return generic errors to clients.

Further improvements include additional XML parser security tests and safer exception handling.

## 15. Conclusion

Unconditional XML parser hardening prevented the tested XXE behavior while preserving legitimate XML comment submission. The project demonstrates vulnerability analysis, source-code remediation and regression verification in a controlled environment.

## References

- [OWASP WebGoat](https://github.com/WebGoat/WebGoat)
- [CWE-611](https://cwe.mitre.org/data/definitions/611.html)
- [OWASP XXE Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/XML_External_Entity_Prevention_Cheat_Sheet.html)
- [JUnit 5](https://junit.org/junit5/)
