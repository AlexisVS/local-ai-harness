/* Runs a program that Linux kills when the harness stops, even if the harness crashed. */
#include <signal.h>
#include <stdio.h>
#include <sys/prctl.h>
#include <unistd.h>

int main(int count, char **arguments)
{
    if (count < 2 || prctl(PR_SET_PDEATHSIG, SIGKILL) != 0) {
        return 1;
    }
    execv(arguments[1], arguments + 1);
    perror(arguments[1]);

    return 127;
}
