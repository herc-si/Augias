# syntax=docker/dockerfile:1
#checkov:skip=CKV_DOCKER_2
FROM alpine

LABEL org.opencontainers.image.title=Augias
LABEL org.opencontainers.image.description="The open-source invoicing platform for freelancers and small businesses"
LABEL org.opencontainers.image.url=https://augias.herc-si.fr
LABEL org.opencontainers.image.source=https://github.com/herc-si/Augias
LABEL org.opencontainers.image.licenses=MIT
LABEL org.opencontainers.image.vendor="HERC SI"

ARG AUGIAS_VERSION=''
ENV AUGIAS_VERSION=${AUGIAS_VERSION}
ENV AUGIAS_ENV=prod
ENV AUGIAS_DEBUG=0
ENV AUGIAS_CONFIG_DIR=/etc/augias
ENV AUGIAS_DOCKER=true

EXPOSE 8765

VOLUME ["/etc/augias"]

COPY augias /usr/local/bin/augias

# The binary runs as an unprivileged user, not root. It unpacks the
# application into its home directory and Caddy keeps its data there too, so
# the user has one; the configuration and attachments directories are its own,
# so a volume mounted on them starts out writable (Docker copies the ownership
# into a new named volume). Port 8765 needs no privilege.
#
# A volume created by an image from before this change belongs to root:
#   docker run --rm -v <volume>:/v alpine chown -R 10001:10001 /v
ARG AUGIAS_UID=10001
RUN addgroup -S -g ${AUGIAS_UID} augias \
    && adduser -S -D -u ${AUGIAS_UID} -G augias -h /home/augias -s /sbin/nologin augias \
    && mkdir -p /etc/augias /var/augias/attachments \
    && chown -R augias:augias /etc/augias /var/augias

USER augias

ENTRYPOINT ["/usr/local/bin/augias"]

CMD ["run", "--disable-https"]
