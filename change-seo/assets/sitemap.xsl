<?xml version="1.0" encoding="UTF-8"?>
<!--
  A sitemap in a browser: the addresses as a table, so an editor can read
  them. A search engine reads the XML, not this sheet.
-->
<xsl:stylesheet version="1.0"
	xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
	xmlns:sm="http://www.sitemaps.org/schemas/sitemap/0.9"
	exclude-result-prefixes="sm">

	<xsl:output method="html" encoding="UTF-8" indent="yes"/>

	<xsl:template match="/">
		<html>
			<head>
				<meta charset="UTF-8"/>
				<title>Sitemap</title>
				<style>
					body { font: 14px/1.5 system-ui, sans-serif; margin: 2rem; color: #1d2327; }
					h1 { font-size: 1.3rem; }
					p { color: #50575e; }
					table { border-collapse: collapse; width: 100%; }
					th, td { text-align: left; padding: .35rem .6rem; border-bottom: 1px solid #dcdcde; }
					th { background: #f6f7f7; }
					a { color: #2271b1; }
					small { color: #787c82; }
				</style>
			</head>
			<body>
				<h1>Sitemap</h1>
				<p>
					<strong><xsl:value-of select="count(//sm:url | //sm:sitemap)"/></strong> addresses.
					<small>The file: <xsl:value-of select="/*/local-name()"/></small>
				</p>
				<table>
					<thead>
						<tr>
							<th>Address</th>
							<th>Last change</th>
						</tr>
					</thead>
					<tbody>
						<xsl:for-each select="//sm:url | //sm:sitemap">
							<tr>
								<td><a href="{sm:loc}"><xsl:value-of select="sm:loc"/></a></td>
								<td><xsl:value-of select="sm:lastmod"/></td>
							</tr>
						</xsl:for-each>
					</tbody>
				</table>
			</body>
		</html>
	</xsl:template>
</xsl:stylesheet>
