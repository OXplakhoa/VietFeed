# Hadoop 3.3.x + JDK 11 + Python 3, built locally (multi-arch base image).
FROM eclipse-temurin:11-jdk-jammy

ARG HADOOP_VERSION=3.3.6
ARG HADOOP_MIRROR=https://dlcdn.apache.org/hadoop/common
ARG HADOOP_ARCHIVE=https://archive.apache.org/dist/hadoop/common

RUN apt-get update \
 && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
      python3 gettext-base procps curl ca-certificates netcat-openbsd \
 && rm -rf /var/lib/apt/lists/*

# Download tarball and verify its SHA-512 against the Apache checksum file.
RUN set -eux; cd /tmp; \
    f=hadoop-${HADOOP_VERSION}.tar.gz; \
    (curl -fsSLO ${HADOOP_MIRROR}/hadoop-${HADOOP_VERSION}/$f || curl -fsSLO ${HADOOP_ARCHIVE}/hadoop-${HADOOP_VERSION}/$f); \
    (curl -fsSL ${HADOOP_MIRROR}/hadoop-${HADOOP_VERSION}/$f.sha512 -o $f.sha512 || curl -fsSL ${HADOOP_ARCHIVE}/hadoop-${HADOOP_VERSION}/$f.sha512 -o $f.sha512); \
    expected=$(grep -oE '[0-9a-fA-F]{128}' $f.sha512 | tr 'A-F' 'a-f'); \
    actual=$(sha512sum $f | cut -d' ' -f1); \
    test "$expected" = "$actual"; \
    tar -xzf $f -C /opt; mv /opt/hadoop-${HADOOP_VERSION} /opt/hadoop; \
    rm -rf /opt/hadoop/share/doc $f $f.sha512

ENV HADOOP_HOME=/opt/hadoop \
    HADOOP_CONF_DIR=/opt/hadoop/etc/hadoop \
    HADOOP_VERSION=${HADOOP_VERSION} \
    PATH=/opt/hadoop/bin:/opt/hadoop/sbin:$PATH \
    HDFS_NAMENODE_USER=root HDFS_DATANODE_USER=root \
    YARN_RESOURCEMANAGER_USER=root YARN_NODEMANAGER_USER=root

COPY conf/ /opt/conf-templates/
COPY entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh && ln -sf /usr/bin/python3 /usr/local/bin/python

ENTRYPOINT ["/entrypoint.sh"]
