/* Closes the private addresses (home and company networks), then runs a program that cannot open them again. */
#include <arpa/inet.h>
#include <net/route.h>
#include <stdio.h>
#include <sys/ioctl.h>
#include <sys/socket.h>
#include <unistd.h>

static const char *const ranges[][2] = {
    {"10.0.0.0", "255.0.0.0"},
    {"100.64.0.0", "255.192.0.0"},
    {"169.254.0.0", "255.255.0.0"},
    {"172.16.0.0", "255.240.0.0"},
    {"192.168.0.0", "255.255.0.0"},
    {"198.18.0.0", "255.254.0.0"},
};

int main(int count, char **arguments)
{
    int network = socket(AF_INET, SOCK_DGRAM | SOCK_CLOEXEC, 0);

    if (count < 2 || network < 0) {
        return 1;
    }
    for (size_t i = 0; i < sizeof ranges / sizeof ranges[0]; i++) {
        struct rtentry route = {.rt_flags = RTF_UP | RTF_REJECT};
        struct sockaddr_in *address = (struct sockaddr_in *) &route.rt_dst;
        struct sockaddr_in *mask = (struct sockaddr_in *) &route.rt_genmask;

        address->sin_family = mask->sin_family = AF_INET;
        inet_pton(AF_INET, ranges[i][0], &address->sin_addr);
        inet_pton(AF_INET, ranges[i][1], &mask->sin_addr);
        if (ioctl(network, SIOCADDRT, &route) != 0) {
            perror("Cannot close the private addresses");
            return 1;
        }
    }
    execv(arguments[1], arguments + 1);
    perror(arguments[1]);

    return 127;
}
