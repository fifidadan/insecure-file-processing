package org.owasp.webgoat.lessons.xxe;

import static org.junit.jupiter.api.Assertions.*;

import org.junit.jupiter.api.Test;

class SecureXmlParserTest {

  private final CommentsCache cache = new CommentsCache();

  @Test
  void legitimateXmlShouldBeAccepted() throws Exception {
    String xml =
        "<comment><text>Normal comment</text></comment>";

    assertNotNull(cache.parseXml(xml, false));
    assertNotNull(cache.parseXml(xml, true));
  }

  @Test
  void malformedXmlShouldBeRejected() {
    String xml =
        "<comment><text>Invalid</comment>";

    assertThrows(Exception.class,
        () -> cache.parseXml(xml, false));
  }

  @Test
  void undefinedEntityShouldBeRejected() {
    String xml =
        "<comment><text>&undefined;</text></comment>";

    assertThrows(Exception.class,
        () -> cache.parseXml(xml, false));
  }

  @Test
  void dtdEntityShouldBeRejected() {
    String xml = """
        <!DOCTYPE comment [
          <!ENTITY sample "DTD_TEST">
        ]>
        <comment><text>&sample;</text></comment>
        """;

    assertThrows(Exception.class,
        () -> cache.parseXml(xml, false));

    assertThrows(Exception.class,
        () -> cache.parseXml(xml, true));
  }
}