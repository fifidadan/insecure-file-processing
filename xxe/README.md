# \# XML External Entity Injection (XXE)

# 

# \*\*CWE-611 — Improper Restriction of XML External Entity Reference\*\*

# 

# \## 1. Project Overview

# 

# This part of the project investigates XML External Entity Injection (XXE) in OWASP WebGoat, demonstrates the vulnerability in an isolated laboratory environment, implements a source-code-level mitigation, and verifies its effectiveness through manual and automated security testing.

# 

# The objective is to demonstrate the complete vulnerability management lifecycle, including vulnerability identification, exploitation, root cause analysis, remediation, and regression testing.

# 

# \## 2. Laboratory Environment

# 

# | Component | Technology |

# |---|---|

# | Target application | OWASP WebGoat v2026.5 |

# | Programming language | Java |

# | XML processing | JAXB and StAX |

# | Containerization | Docker |

# | Security testing | Burp Suite |

# | Automated testing | JUnit 5 |

# | Version control | Git and GitHub |

# 

# Two separate application instances were deployed:

# 

# | Instance | Address |

# |---|---|

# | Vulnerable WebGoat | http://localhost:8080/WebGoat |

# | Mitigated WebGoat | http://localhost:8081/WebGoat |

# 

# Both instances were used exclusively within a local educational environment.

# 

# \## 3. Vulnerability Overview

# 

# XML External Entity Injection occurs when an application processes untrusted XML input using an insecurely configured XML parser.

# 

# Depending on the application configuration and available resources, XXE vulnerabilities may lead to:

# 

# \- Unauthorized access to local files.

# \- Sensitive information disclosure.

# \- Server-Side Request Forgery (SSRF).

# \- Denial of Service (DoS).

# 

# \## 4. Vulnerability Demonstration

# 

# The Simple XXE lesson in OWASP WebGoat was selected as the target.

# 

# First, a legitimate XML comment was submitted to establish baseline application behavior. The HTTP request was intercepted using Burp Suite.

# 

# The vulnerable application was then tested with an XML external entity reference. The server processed the entity, and WebGoat confirmed successful completion of the assignment.

# 

# Observed response:

# 

# ```json

# {

# &#x20; "assignment": "SimpleXXE",

# &#x20; "lessonCompleted": true

# }

# ```

# 

# This confirmed the presence of the vulnerability in the tested configuration.

# 

# \## 5. Root Cause Analysis

# 

# The vulnerable XML processing logic was located in:

# 

# `src/main/java/org/owasp/webgoat/lessons/xxe/CommentsCache.java`

# 

# The application uses `XMLInputFactory` to create an XML stream reader and JAXB to deserialize XML input.

# 

# In the original implementation, security restrictions were applied conditionally, depending on the `securityEnabled` parameter.

# 

# Consequently, XML input processed with security restrictions disabled could resolve external entities.

# 

# \## 6. Mitigation

# 

# The XML parser configuration was modified to enforce secure processing for all untrusted XML input.

# 

# ```java

# var jc = JAXBContext.newInstance(Comment.class);

# var xif = XMLInputFactory.newInstance();

# 

# xif.setProperty(XMLInputFactory.SUPPORT\_DTD, false);

# xif.setProperty(

# &#x20;   XMLInputFactory.IS\_SUPPORTING\_EXTERNAL\_ENTITIES, false);

# xif.setProperty(XMLConstants.ACCESS\_EXTERNAL\_DTD, "");

# xif.setProperty(XMLConstants.ACCESS\_EXTERNAL\_SCHEMA, "");

# 

# var xsr = xif.createXMLStreamReader(new StringReader(xml));

# ```

# 

# The implemented security controls are:

# 

# | Security control | Purpose |

# |---|---|

# | SUPPORT\_DTD = false | Disables DTD processing |

# | IS\_SUPPORTING\_EXTERNAL\_ENTITIES = false | Disables external entity processing |

# | ACCESS\_EXTERNAL\_DTD = "" | Restricts external DTD access |

# | ACCESS\_EXTERNAL\_SCHEMA = "" | Restricts external schema access |

# | Unconditional configuration | Enforces protection regardless of the securityEnabled parameter |

# 

# The source code changes are available in \[webgoat-xxe-fix.patch](mitigation/webgoat-xxe-fix.patch).

# 

# The patch also includes a Dockerfile adjustment to install curl for the laboratory environment. This adjustment is unrelated to the XXE mitigation itself.

# 

# \## 7. Mitigation Verification

# 

# The mitigated application was rebuilt and deployed in a separate Docker container.

# 

# The same XXE test was repeated against the protected instance using Burp Suite.

# 

# The application returned:

# 

# ```text

# XMLStreamException:

# The entity "root" was referenced, but not declared.

# ```

# 

# The assignment remained incomplete:

# 

# ```json

# {

# &#x20; "assignment": "SimpleXXE",

# &#x20; "lessonCompleted": false

# }

# ```

# 

# The external entity was not successfully resolved.

# 

# Although the application returned HTTP 200 OK, the response body confirmed that the XML processing operation failed.

# 

# \## 8. Automated Security Testing

# 

# Four JUnit test methods were implemented in \[SecureXmlParserTest.java](tests/SecureXmlParserTest.java).

# 

# | Test | Expected behavior |

# |---|---|

# | legitimateXmlShouldBeAccepted | Accept valid XML |

# | malformedXmlShouldBeRejected | Reject malformed XML |

# | undefinedEntityShouldBeRejected | Reject undefined entity references |

# | dtdEntityShouldBeRejected | Reject XML containing a DTD-defined entity reference |

# 

# The legitimate XML and DTD entity tests cover both values of the securityEnabled parameter.

# 

# The automated tests complement the manual external entity verification performed using Burp Suite.

# 

# \## 9. Regression Testing

# 

# Regression testing was performed to ensure that the security fix did not break legitimate application functionality.

# 

# A normal XML comment was submitted to the mitigated application.

# 

# The comment was successfully processed and displayed in the WebGoat user interface.

# 

# This confirmed that legitimate XML comment submission remained functional after the security changes.

# 

# \## 10. Results

# 

# | Test case | Application | Observed result |

# |---|---|---|

# | XXE vulnerability demonstration | Vulnerable | Successful |

# | XXE mitigation verification | Mitigated | Blocked |

# | Legitimate XML submission | Mitigated | Successful |

# | Comment display | Mitigated | Successful |

# 

# The implemented mitigation prevented the tested XXE behavior while preserving legitimate XML processing functionality.

# 

# \## 11. Repository Structure

# 

# ```text

# xxe/

# ├── README.md

# ├── .gitignore

# ├── mitigation/

# │   └── webgoat-xxe-fix.patch

# ├── tests/

# │   └── SecureXmlParserTest.java

# └── screenshots/

# &#x20;   └── Experimental evidence

# ```

# 

# The local WebGoat source directory is excluded from version control. The repository stores the mitigation patch, automated tests, documentation, and experimental evidence instead of duplicating the complete upstream project.

# 

# \## 12. Reproduction Overview

# 

# 1\. Obtain the OWASP WebGoat v2026.5 source code.

# 2\. Build and deploy the original application in a local environment.

# 3\. Apply the provided mitigation patch to a separate copy of the source code.

# 4\. Place the provided JUnit test class in the corresponding WebGoat test package.

# 5\. Build and deploy the mitigated application.

# 6\. Execute the automated tests.

# 7\. Compare the behavior of the original and mitigated XML parsers.

# 8\. Verify that legitimate XML comments remain functional.

# 

# \## 13. Experimental Evidence

# 

# Screenshots documenting the environment setup, source code analysis, application builds, security testing, mitigation verification, and regression testing are available in the \[screenshots directory](screenshots/).

# 

# \## 14. Limitations and Further Improvements

# 

# The mitigation was verified against the selected XXE scenario and legitimate XML comment submission. These results do not constitute a comprehensive security assessment of the entire WebGoat application.

# 

# Additionally, the mitigated application returns detailed Java exception stack traces to the client. In a production environment, detailed exceptions should be recorded in server-side logs rather than exposed to users.

# 

# Further improvements may include additional XML parser security tests and improved exception handling.

# 

# \## 15. Conclusion

# 

# The project demonstrated the identification and remediation of an XML External Entity Injection vulnerability in OWASP WebGoat.

# 

# The vulnerability was addressed through unconditional XML parser hardening rather than input filtering alone.

# 

# Manual verification confirmed that the tested external entity was blocked, while regression testing demonstrated that legitimate XML comment submission remained functional.

# 

# \## References

# 

# \- \[OWASP WebGoat](https://github.com/WebGoat/WebGoat)

# \- \[CWE-611](https://cwe.mitre.org/data/definitions/611.html)

# \- \[OWASP XML External Entity Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/XML\_External\_Entity\_Prevention\_Cheat\_Sheet.html)

# \- \[JUnit 5](https://junit.org/junit5/)



