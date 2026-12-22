import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type Confirmation = {
    title: string;
    description: string;
    action: string;
    destructive?: boolean;
    onConfirm: () => void;
};

/** A yes/no question before an action that is hard to take back. */
export function ConfirmDialog({
    confirmation,
    onClose,
}: {
    confirmation: Confirmation | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={confirmation !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="sm:max-w-md">
                {confirmation && (
                    <>
                        <DialogHeader>
                            <DialogTitle>{confirmation.title}</DialogTitle>
                            <DialogDescription>
                                {confirmation.description}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter className="gap-2">
                            <Button variant="ghost" onClick={onClose}>
                                Cancel
                            </Button>
                            <Button
                                variant={
                                    confirmation.destructive
                                        ? 'destructive'
                                        : 'default'
                                }
                                onClick={() => {
                                    onClose();
                                    confirmation.onConfirm();
                                }}
                            >
                                {confirmation.action}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
