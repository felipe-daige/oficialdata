// Solver da prova de trabalho do Anubis (techaro), algoritmos `fast`/`slow`:
// sha256(randomData + decimal(nonce)) com `difficulty` dígitos hex zero no início.
// Medido em 2026-10-16 no TRT23 (dificuldade 8): ~11,8 M hash/s com 2 threads, 330 s.
// Uso: anubis-pow <randomData> <difficulty 1..16> <threads 1..64>
// Saída: {"nonce":N,"hash":"...","segundos":S}. Compilar com build.sh (estático, musl).
#define OPENSSL_SUPPRESS_DEPRECATED
#include <openssl/sha.h>
#include <pthread.h>
#include <stdatomic.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static int difficulty, threads;
static SHA256_CTX midstate;
static atomic_int found = 0;
static unsigned long long found_nonce;
static unsigned char found_hash[32];

static int aceita(const unsigned char *h) {
    int zero_bytes = difficulty / 2;
    for (int i = 0; i < zero_bytes; i++) if (h[i]) return 0;
    if (difficulty % 2 && (h[zero_bytes] >> 4)) return 0;
    return 1;
}

static void *work(void *arg) {
    unsigned long long nonce = (unsigned long long)(size_t)arg;
    char buf[32];
    unsigned char h[32];
    while (!atomic_load_explicit(&found, memory_order_relaxed)) {
        SHA256_CTX c = midstate;
        int n = snprintf(buf, sizeof buf, "%llu", nonce);
        SHA256_Update(&c, buf, (size_t)n);
        SHA256_Final(h, &c);
        if (aceita(h)) {
            int esperado = 0;
            if (atomic_compare_exchange_strong(&found, &esperado, 1)) {
                found_nonce = nonce;
                memcpy(found_hash, h, 32);
            }
            break;
        }
        nonce += (unsigned long long)threads;
    }
    return NULL;
}

int main(int argc, char **argv) {
    if (argc != 4) { fprintf(stderr, "uso: anubis-pow <randomData> <difficulty> <threads>\n"); return 2; }
    const char *data = argv[1];
    difficulty = atoi(argv[2]);
    threads = atoi(argv[3]);
    if (strlen(data) == 0 || difficulty < 1 || difficulty > 16 || threads < 1 || threads > 64) {
        fprintf(stderr, "argumentos invalidos\n");
        return 2;
    }
    SHA256_Init(&midstate);
    SHA256_Update(&midstate, data, strlen(data));

    struct timespec t0, t1;
    clock_gettime(CLOCK_MONOTONIC, &t0);
    pthread_t th[64];
    for (int i = 0; i < threads; i++) pthread_create(&th[i], NULL, work, (void *)(size_t)i);
    for (int i = 0; i < threads; i++) pthread_join(th[i], NULL);
    clock_gettime(CLOCK_MONOTONIC, &t1);

    double s = (double)(t1.tv_sec - t0.tv_sec) + (double)(t1.tv_nsec - t0.tv_nsec) / 1e9;
    printf("{\"nonce\":%llu,\"hash\":\"", found_nonce);
    for (int i = 0; i < 32; i++) printf("%02x", found_hash[i]);
    printf("\",\"segundos\":%.2f}\n", s);
    return 0;
}
