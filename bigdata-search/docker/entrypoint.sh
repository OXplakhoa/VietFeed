#!/usr/bin/env bash
# Renders Hadoop XML from templates (values come from env / repo .env), then
# starts the role: "master" = NameNode + ResourceManager + JobHistory,
# "worker" = DataNode + NodeManager.
set -euo pipefail
for t in /opt/conf-templates/*.xml; do
  envsubst < "$t" > "$HADOOP_CONF_DIR/$(basename "$t")"
done
echo "export JAVA_HOME=$JAVA_HOME" >> "$HADOOP_CONF_DIR/hadoop-env.sh"

export HDFS_NAMENODE_OPTS="-Xmx${NAMENODE_HEAP_MB:-1024}m"
export YARN_RESOURCEMANAGER_OPTS="-Xmx${RESOURCEMANAGER_HEAP_MB:-1024}m"
export HDFS_DATANODE_OPTS="-Xmx${DATANODE_HEAP_MB:-768}m"
export YARN_NODEMANAGER_OPTS="-Xmx${NODEMANAGER_HEAP_MB:-768}m"
export MAPRED_HISTORYSERVER_OPTS="-Xmx256m"

case "${1:-}" in
  master)
    if [ ! -f /hadoop/dfs/name/current/VERSION ]; then
      hdfs namenode -format -nonInteractive -force -clusterId vfsearch
    fi
    hdfs --daemon start namenode
    mapred --daemon start historyserver
    exec yarn resourcemanager
    ;;
  worker)
    until nc -z namenode 9000; do echo "waiting for namenode"; sleep 2; done
    hdfs --daemon start datanode
    exec yarn nodemanager
    ;;
  *) exec "$@" ;;
esac
